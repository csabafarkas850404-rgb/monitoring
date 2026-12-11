<?php

namespace App\Services;

use App\Contracts\LegalAcceptanceRepository;
use App\Models\DynamoAuditLog;
use App\Models\ErrorSubscription;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * GDPR 15. és 20. cikk (hozzáférési és adathordozhatósághoz való jog)
 * önkiszolgáló megvalósítása - a userhez tartozó, MySQL-ben és DynamoDB-ben
 * tárolt adatok egyetlen JSON-dokumentumba gyűjtve. A dokumentumot a
 * GenerateAccountExportJob íratja fájlba (a kérést és az auditot lásd
 * AccountExportRequestService): a szakaszok tömbök; egy nagy szakasz Closure-ként
 * (stream-író) is megadható, ilyenkor lapozva, folyamatosan kerül a fájlba,
 * így a memóriahasználat nem függ a fiók méretétől.
 */
class AccountExportService
{
    public function __construct(
        private readonly PaymentRecordService $paymentRecordService,
        private readonly LegalAcceptanceRepository $legalAcceptanceRepository,
        private readonly UserAuditTrailService $userAuditTrailService,
    ) {}

    /**
     * A teljes export JSON-ja egy írható stream-be. A kulcsok sorrendje és az
     * értékek az exportdokumentum egyetlen definíciója (lásd sections()).
     *
     * @param  resource  $stream
     */
    public function writeTo(User $user, $stream): void
    {
        $this->write($stream, '{');
        $first = true;

        foreach ($this->sections($user) as $key => $value) {
            $this->write($stream, ($first ? '' : ',').$this->encode($key).':');
            $first = false;

            if ($value instanceof Closure) {
                // A streamelt szakasz maga írja ki a tartalmát.
                $value($stream);

                continue;
            }

            $this->write($stream, $this->encode($value));
        }

        $this->write($stream, '}');
    }

    /**
     * Az export szakaszai kulcs => érték párokként; az érték vagy kész adat,
     * vagy egy Closure, ami a streamre írja a szakasz JSON-ját.
     *
     * @return iterable<string, mixed>
     */
    private function sections(User $user): iterable
    {
        $billingAccount = $user->billingAccount;

        $f = fn (string $key) => __("account-export.fields.{$key}");

        yield $f('profile') => [
            $f('name') => $user->name,
            $f('email') => $user->email,
            $f('phone') => $user->phone,
            $f('language') => $user->locale,
            $f('account_type') => $user->profile?->account_type?->value,
            $f('company_name') => $user->profile?->company_name,
            $f('website') => $user->profile?->website,
            $f('company_size') => $user->profile?->company_size?->value,
            $f('job_title') => $user->profile?->job_title,
            $f('use_case') => $user->profile?->use_case?->value,
            $f('timezone') => $user->profile?->timezone,
            $f('registered_at') => $user->created_at?->toIso8601String(),
        ];

        yield $f('social_accounts') => $user->socialAccounts->map(fn ($account) => [
            $f('provider') => $account->provider,
            $f('created_at') => $account->created_at?->toIso8601String(),
        ])->all();

        // A LegalAcceptanceRepository absztrakción megy (nem közvetlen
        // Eloquent lekérdezés), hogy ugyanazt a forrást olvassa, mint a
        // user-facing /compliance/history nézet (PublicComplianceController::history())
        // - így ha valaha átállítanák a `legal-compliance.acceptance.driver`
        // configot 'dynamodb'-re, a kettő EGYÜTT váltana forrást, nem
        // csúszna szét egymástól függetlenül.
        yield $f('legal_acceptances') => $this->legalAcceptanceRepository->getHistoryForUser($user->id)->map(fn ($acceptance) => [
            $f('type') => $acceptance->type,
            $f('version') => $acceptance->version,
            $f('country') => $acceptance->country_code,
            $f('accepted_at') => $acceptance->created_at?->toIso8601String(),
        ])->all();

        yield $f('billing_details') => $billingAccount ? [
            $f('name') => $billingAccount->name,
            $f('tax_number') => $billingAccount->tax_number,
            $f('email') => $billingAccount->email,
        ] : null;

        yield $f('invoices') => $billingAccount
            ? $billingAccount->invoices()->get()->map(fn ($invoice) => [
                $f('invoice_number') => $invoice->invoice_number,
                $f('amount') => $invoice->total,
                $f('currency') => $invoice->currency,
                $f('issued_at') => $invoice->created_at?->toIso8601String(),
                // A vevő helyének bizonyítékai (lásd az invoices tábla tax_country/card_country/ip_country oszlopait).
                $f('tax_country') => $invoice->tax_country,
                $f('card_country') => $invoice->card_country,
                $f('ip_country') => $invoice->ip_country,
            ])->all()
            : [];

        yield $f('subscriptions') => $user->subscriptions->map(fn ($subscription) => [
            $f('type') => $subscription->type,
            $f('stripe_status') => $subscription->stripe_status,
            $f('created_at') => $subscription->created_at?->toIso8601String(),
        ])->all();

        yield $f('payment_history') => $this->paymentRecordService->getForUser($user->id)->map(fn ($payment) => [
            $f('type') => $payment->type,
            $f('status') => $payment->status,
            $f('amount') => $payment->amount,
            $f('currency') => $payment->currency,
            $f('date') => $payment->created_at,
        ])->all();

        // A hibaoldali "értesítsetek a javításról" feliratkozások (e-mail-címmel) - ugyanaz
        // a kör, amit a fióktörlés töröl (lásd AccountDeletionService::deleteErrorSubscriptions()).
        yield $f('error_subscriptions') => $this->errorSubscriptionsOf($user)->map(fn (ErrorSubscription $subscription) => [
            $f('email') => $subscription->email,
            $f('language') => $subscription->locale,
            $f('page') => $subscription->reportedError?->route_name,
            $f('status') => $subscription->reportedError?->status->value,
            $f('resolution_message') => $subscription->resolution_message,
            $f('created_at') => $subscription->created_at?->toIso8601String(),
        ])->all();

        // Art. 15 (hozzáférési jog) - a fiókjához köthető audit-eseményeket
        // (a DynamoDB audit_logs 30 napos ablakában megmaradt része) is
        // beleértjük, ugyanazzal a feloldással, mint amit az admin
        // "Felhasználóra keresés / Összes" fül használ - lásd
        // UserAuditTrailService docblockja.
        yield from app(MonitoringAccountData::class)->exportSections($user, $f);

        yield $f('audit_events') => $this->userAuditTrailService->historyForAllTypes($user)->map(fn (DynamoAuditLog $entry) => [
            $f('type') => UserAuditTrailService::types()[$entry->auditable_type] ?? $entry->auditable_type,
            $f('event') => $entry->event,
            $f('date') => $entry->created_at,
            $f('old_values') => $entry->old_values,
            $f('new_values') => $entry->new_values,
        ])->all();
    }

    /**
     * A fiókhoz kötött, és megerősített címnél az ugyanezzel a címmel beadott feliratkozások.
     *
     * @return Collection<int, ErrorSubscription>
     */
    private function errorSubscriptionsOf(User $user): Collection
    {
        $email = $user->hasVerifiedEmail() ? mb_strtolower($user->email) : null;

        return ErrorSubscription::with('reportedError')
            ->where(fn ($query) => $query->where('user_id', $user->id)
                ->when($email !== null, fn ($query) => $query->orWhere('email', $email)))
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Ugyanazok a JSON-beállítások, mint a response()->json()-nál, az érvénytelen
     * UTF-8 bájtokat (régi szöveg) pedig helyettesíti: egy hibás karakter
     * miatt ne bukjon el az egész export.
     */
    private function encode(mixed $value): string
    {
        return json_encode($value, JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  resource  $stream
     */
    private function write($stream, string $chunk): void
    {
        if (fwrite($stream, $chunk) === false) {
            throw new RuntimeException('Nem sikerült az exportfájl írása.');
        }
    }
}
