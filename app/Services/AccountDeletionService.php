<?php

namespace App\Services;

use App\Enums\AppealStatus;
use App\Enums\EventInvitePlan;
use App\Enums\ReportStatus;
use App\Enums\SubscriptionPlan;
use App\Exceptions\AccountDeletionInProgressException;
use App\Exceptions\AppleTokenRevocationException;
use App\Jobs\DeleteUserDynamoDataJob;
use App\Jobs\RedactUserAuditTrailJob;
use App\Models\AccountExport;
use App\Models\ErrorSubscription;
use App\Models\Profile;
use App\Models\RefreshToken;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Models\UserRegion;
use App\Services\RefundPolicies\EuWithdrawalRefundPolicy;
use App\Services\Social\AppleAuthService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;
use Stripe\Subscription as StripeSubscription;
use Throwable;

/**
 * GDPR 17. cikk ("elfeledtetéshez való jog") önkiszolgáló megvalósítása -
 * lásd AccountController::destroy().
 *
 * Szándékosan NEM töröl mindent visszavonhatatlanul: a billing_accounts/
 * invoices MySQL sorok (számviteli megőrzési kötelezettség, GDPR 17. cikk
 * (3) b) pont) és a DynamoPaymentRecord napló (ugyanaz az indoklás, lásd
 * DeleteUserDynamoDataJob docblockja) megmaradnak, a `users` sor pedig nem
 * fizikailag törlődik, hanem anonimizálva + soft-delete-elve (lásd
 * User::$deleted_at) - ez tartja meg a referenciális integritást ezekhez a
 * megőrzendő rekordokhoz. Megmaradnak még a visszaélés-megelőzési és
 * jogi bizonyító jellegű rekordok: a bejelentések és fellebbezések váza (ok, státusz,
 * időpontok; a szöveges/személyes tartalmuk kitakarva, lásd anonymizeModerationRecords()) és
 * a jogi elfogadási napló.
 *
 * Hogy egy törlés után pontosan mi maradt meg, azt az admin "Törölt fiók ellenőrzése"
 * oldal (AdminUserController::deletedData(), AccountResidualDataService) listázza.
 */
class AccountDeletionService
{
    public function __construct(
        private readonly UserAuditTrailService $userAuditTrailService,
        private readonly UserLocationService $userLocationService,
        private readonly AbuseSignalService $abuseSignalService,
        private readonly WithdrawalRefundService $withdrawalRefunds,
        private readonly UserSafetyService $userSafetyService,
        private readonly UserCacheClearingService $userCacheClearing,
        private readonly AppleAuthService $appleAuth,
    ) {}

    /**
     * A törlés megerősítő ablakához: a user érvényes előfizetései (a meccs-
     * és az esemény-meghívó csomag külön Cashier "type") és hogy az adott
     * előfizetés még az elállási határidőn belül van-e - ilyenkor a user
     * a törlés ELŐTT élhet az elállási jogával (a törlés után az anonimizált
     * fiókot már nem tudjuk azonosítani).
     *
     * @return list<array{label: string, withinWithdrawalWindow: bool}>
     */
    public function activeSubscriptionSummaries(User $user): array
    {
        $summaries = [];

        foreach ($user->subscriptions as $subscription) {
            if (! $subscription->valid()) {
                continue;
            }

            $label = match ($subscription->type) {
                'default' => SubscriptionPlan::forUser($user)->label(),
                EventInvitePlan::subscriptionType() => EventInvitePlan::forUser($user)->label(),
                default => $subscription->type,
            };

            $summaries[] = [
                'label' => $label,
                'withinWithdrawalWindow' => $subscription->created_at !== null
                    && $subscription->created_at->gt(now()->subDays(EuWithdrawalRefundPolicy::WITHDRAWAL_WINDOW_DAYS))
                    && $this->withdrawalRefunds->hasStatutoryRight($user),
            ];
        }

        return $summaries;
    }

    /**
     * MINDEN, a Stripe-ban még élő előfizetést azonnal lemond (nem csak a "default"-ot -
     * az esemény-meghívó csomag külön Cashier type, e nélkül a törölt fiók
     * mellett tovább futott volna), időarányos jóváírás nélkül: a törlés
     * nem jár visszatérítéssel (a nem kért jóváírás különben a Stripe-ban
     * függőben maradna, és az anonimizált fióknak sosem fizetődne ki).
     *
     * Nem csak az érvényeseket (valid()): a sikertelen megújítás utáni
     * (past_due), a behajthatatlannak jelölt (unpaid) és a hiányos (incomplete)
     * előfizetés nyitott számláját a Stripe tovább próbálja beszedni -
     * korábban a törölt fiók kártyáját is terhelte, és mivel a webhook a
     * törölt usert nem találta, számla sem készült róla. A lemondás a Stripe-ban
     * leállítja a nyitott számlák automatikus beszedését.
     *
     * Végül a Stripe-ban is megnézi a vevő élő előfizetéseit: egy el nem
     * jutott webhook miatt a helyi táblából hiányzó előfizetés is megszűnik.
     *
     * @throws ApiErrorException
     */
    private function cancelActiveSubscriptions(User $user): void
    {
        $cancelledIds = [];

        foreach ($user->subscriptions as $subscription) {
            if ($this->isLiveInStripe($subscription->stripe_status) && ! $subscription->ended()) {
                $subscription->noProrate()->cancelNow();
                $cancelledIds[] = $subscription->stripe_id;
            }
        }

        if (! $user->hasStripeId()) {
            return;
        }

        $stripeSubscriptions = Cashier::stripe()->subscriptions->all(['customer' => $user->stripe_id, 'limit' => 100]);

        foreach ($stripeSubscriptions->autoPagingIterator() as $stripeSubscription) {
            if (in_array($stripeSubscription->id, $cancelledIds, true) || ! $this->isLiveInStripe($stripeSubscription->status)) {
                continue;
            }

            Cashier::stripe()->subscriptions->cancel($stripeSubscription->id, ['prorate' => false]);
            $user->subscriptions->firstWhere('stripe_id', $stripeSubscription->id)?->markAsCanceled();
        }
    }

    /**
     * A Stripe-ban még élő (terhelhető) előfizetés-állapot - a canceled és az
     * incomplete_expired végállapot.
     */
    private function isLiveInStripe(?string $stripeStatus): bool
    {
        return ! in_array($stripeStatus, [StripeSubscription::STATUS_CANCELED, StripeSubscription::STATUS_INCOMPLETE_EXPIRED], true);
    }

    /**
     * @throws ApiErrorException ha a Stripe előfizetés lemondása elhasal -
     *                           ez esetben SZÁNDÉKOSAN nem folytatjuk a törlést (lásd
     *                           AccountController::destroy()), nehogy egy törölt/elérhetetlen
     *                           fiók mellett tovább fusson egy élő, fizető előfizetés.
     * @throws AppleTokenRevocationException ha az Apple-token visszavonása elhasal -
     *                                       a törlés ilyenkor sem folytatódik (az App Store megköveteli a visszavonást).
     * @throws AccountDeletionInProgressException ha ugyanennek a fióknak a törlése már fut.
     *
     * A commit utáni lépések (avatar, GPS-pozíció, DynamoDB/audit job, cache) egymástól
     * függetlenek: bármelyik hibája csak jelentve lesz (report()), a többi lefut, és a metódus
     * normálisan tér vissza - a fiók ekkor már ténylegesen törölt, a hívó nem jelezhet
     * "sikertelen törlést". A visszamaradt adatot az admin "Törölt fiók ellenőrzése" oldal
     * (AccountResidualDataService) mutatja.
     *
     * A web- és admin-törlés nem tudja a kiadott mobil access tokeneket a blacklistre tenni
     * (az csak a token jti-jét ismeri). Nincs rá szükség: az `api.gates` middleware
     * (EnsureApiAccessGates) minden kérésnél betölti a usert, a soft-delete-elt sor nem
     * található, ezért 401. Csak a gate nélküli, claim-alapú útvonalakon él a token a
     * lejáratáig (alapból 300 mp).
     */
    public function deleteAccount(User $user): void
    {
        if ($user->trashed()) {
            return;
        }

        // Kettős elküldés / párhuzamos admin-és-saját törlés ellen: a második hívás nem futhat
        // le még egyszer (kétszeres Stripe-lemondás, kettős job).
        $lock = Cache::lock('account_deletion:'.$user->id, 600);

        if (! $lock->get()) {
            throw new AccountDeletionInProgressException;
        }

        try {
            $this->runDeletion($user);
        } finally {
            $lock->release();
        }
    }

    private function runDeletion(User $user): void
    {
        // A (típus => ID-k) feloldást MÉG a lenti mutációk (social fiókok
        // törlése, majd a user anonimizálása) ELŐTT végezzük el - utána a
        // relációk egy része (pl. a törölt social fiókok) már nem lenne
        // feloldható, a RedactUserAuditTrailJob viszont pontosan ezekre az
        // ID-kra keresi meg a régi audit-bejegyzéseket.
        $auditIdsByType = $this->userAuditTrailService->resolveAllIds($user);

        // A valódi e-mail-cím az anonimizálás után már nem olvasható - a vendégként, ugyanezzel a
        // címmel beadott támogatási jegyek megtalálásához előre eltesszük.
        $originalEmail = $user->email;

        // Külső hívások: a tranzakció előtt. Ha valamelyik elhasal, a törlés
        // még semmit nem módosított (lásd a @throws-t).
        //
        // Az Apple refresh token(ek) visszavonása a fiók megszüntetésekor az
        // App Store előírása (5.1.1(v)). Az előfizetések lemondása ELŐTT: egy
        // elhasaló visszavonás után a lemondott előfizetés mellett maradna a fiók.
        // A token a social_accounts sorban él, amit a tranzakció töröl.
        $this->appleAuth->revokeAllFor($user);

        $this->cancelActiveSubscriptions($user);

        // Az avatar fájlt csak a sikeres commit után töröljük (lent) - ha a
        // tranzakció visszagördül, a profil továbbra is erre a fájlra mutat.
        $avatarPath = $user->profile?->avatar_path;

        // Ugyanígy az adatexport fájlja (a sor a tranzakcióban törlődik): a teljes fiókadatot
        // tartalmazó fájl nem maradhat a diszken. Egy épp futó export jobja a sor hiányát
        // látva maga törli a már feltöltött fájlt (GenerateAccountExportJob::handle()).
        $exportPath = AccountExport::query()->find($user->id)?->path;

        // Az összes MySQL-írás egy tranzakcióban: korábban egy félúton
        // elhasaló lépés után a fiók félig törölve maradt (pl. a social
        // fiókok és a tiltások már törölve, a user viszont még élt és be
        // tudott lépni), miközben a DynamoDB-adatokat törlő job már elindult.
        DB::transaction(function () use ($user, $originalEmail): void {
            // Az e-mail anonimizálása ELŐTT: tiltott fióknál a tiltás, vásárlásos
            // fióknál a 12 hónapos (config) elállás-visszaélés elleni bejegyzés
            // (e-mail, kártya) - csak hash, lásd AbuseSignalService.
            $this->abuseSignalService->rememberOnDeletion($user);

            $user->socialAccounts()->delete();

            AccountExport::query()->whereKey($user->id)->delete();

            // API refresh tokenek, régió-előzmény, tiltások, támogatási jegyek: személyes/azonosító
            // adatok, amiknek a törölt fióknál nincs szerepe (a bejelentések és fellebbezések váza
            // visszaélés-megelőzési bizonyítékként marad, a személyes tartalmuk viszont kitakarva).
            RefreshToken::where('user_id', $user->id)->delete();
            // A függő jelszó-visszaállító token sora a valódi e-mail-címet
            // tárolja - az anonimizálás ELŐTT, amíg a cím még ismert.
            Password::broker()->getRepository()->delete($user);
            UserRegion::where('user_id', $user->id)->delete();
            $this->userSafetyService->removeBlocksOf($user->id);
            // Vendég-jegyeket csak megerősített címnél törlünk: a megadott címet a vendég
            // jegyénél senki nem ellenőrizte (lásd User::visibleSupportTickets()).
            $this->deleteSupportTickets($user->id, $user->hasVerifiedEmail() ? $originalEmail : null);
            // A hibaoldali "értesítsetek a javításról" feliratkozások e-mail-címet tárolnak, és a
            // hiba lezárásakor levél megy rájuk (NotifySubscribersJob) - ugyanaz a szabály, mint a
            // támogatási jegyeknél: a sajátjai, és megerősített címnél a vendégként beadottak is.
            $this->deleteErrorSubscriptions($user->id, $user->hasVerifiedEmail() ? $originalEmail : null);
            $this->anonymizeModerationRecords($user->id);

            $user->profile?->forceFill([
                'gender' => null,
                'birthdate' => null,
                'avatar_path' => null,
                'illustrated_avatar_key' => null,
                'looking_for' => null,
                'discover_age_min' => null,
                'discover_age_max' => null,
                'discover_distance_min_km' => null,
                'discover_distance_max_km' => null,
            ])->save();

            // A függőben lévő e-mail-csere címe valódi cím, a TOTP-titok pedig
            // hitelesítő adat - a törölt fióknál egyiknek sincs már szerepe.
            $user->forceFill([
                'name' => __('account.deleted_user_placeholder'),
                'email' => $this->anonymizedEmail($user->id),
                'pending_email' => null,
                'password' => null,
                'remember_token' => null,
                'mfa_totp_secret' => null,
                'mfa_totp_confirmed_at' => null,
                'phone' => null,
                'phone_hash' => null,
                'phone_verified_at' => null,
                'default_region_code' => null,
                'default_country_code' => null,
                'temp_region_code' => null,
                'deleted_at' => now(),
            ])->save();
        });

        // A commit után: a többi tár (S3, a "locations" Postgres, DynamoDB a
        // jobokon át) nem lehet a MySQL-tranzakció része, és a jobok csak a
        // már ténylegesen törölt fiókra indulhatnak. Minden lépés külön védett.
        $this->afterCommitStep(function () use ($avatarPath): void {
            if ($avatarPath) {
                Storage::disk(Profile::AVATAR_DISK)->delete($avatarPath);
            }
        });

        $this->afterCommitStep(function () use ($exportPath): void {
            if ($exportPath) {
                Storage::disk(config('account-export.disk'))->delete($exportPath);
            }
        });

        // A tárolt GPS-koordináta személyes adat (GDPR 17. cikk) - korábban a
        // fióktörlés után is a "locations" Postgresben maradt.
        $this->afterCommitStep(fn () => $this->userLocationService->clearLocation($user));

        $this->afterCommitStep(fn () => DeleteUserDynamoDataJob::dispatch($user->id));
        $this->afterCommitStep(fn () => RedactUserAuditTrailJob::dispatch($user->id, $auditIdsByType));

        // A user minden cache-elt adata (régió, profil, számlálók...) - a törölt sor mellett ne éljen tovább.
        $this->afterCommitStep(fn () => $this->userCacheClearing->clear($user));
    }

    /**
     * Egy commit utáni lépés futtatása: a hibát jelenti, de nem dobja tovább, így a
     * következő lépések is lefutnak.
     */
    private function afterCommitStep(callable $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * A törölt user bejelentéseinek és fellebbezéseinek személyes tartalma kitakarva, a váz marad
     * (ok, státusz, időpontok - visszaélés-megelőzés, statisztika):
     * - bejelentőként: a saját leírása és a bizonyíték-pillanatkép általa írt üzenetei;
     * - bejelentettként: a bejelentő leírása, a pillanatkép, az AI-összefoglaló és a döntési megjegyzés
     *   (a bejelentett fiók már nem létezik, nincs mit elbírálni - a még függő jelentések
     *   ezért admin nélkül "elutasítva" státusszal lezárulnak);
     * - fellebbezőként: az üzenete és az admin válasza (a még függő fellebbezés lezárul).
     * Közvetlen DB-írás (nem a modell), hogy a HasQueuedAudits ne naplózza a kitakart szövegeket.
     */
    private function anonymizeModerationRecords(int $userId): void
    {
        DB::table('user_reports')->where('reporter_id', $userId)->orderBy('id')->each(function (object $report) use ($userId) {
            $snapshot = json_decode((string) $report->evidence_snapshot, true);

            DB::table('user_reports')->where('id', $report->id)->update([
                'description' => null,
                'evidence_snapshot' => is_array($snapshot)
                    ? json_encode(array_map(
                        fn (array $message) => ($message['sender_id'] ?? null) === $userId ? [...$message, 'body' => ''] : $message,
                        $snapshot,
                    ), JSON_UNESCAPED_UNICODE)
                    : $report->evidence_snapshot,
            ]);
        });

        DB::table('user_reports')->where('reported_user_id', $userId)->update([
            'description' => null,
            'evidence_snapshot' => null,
            'ai_summary' => null,
            'resolution_note' => null,
        ]);

        // A még függő bejelentések lezárulnak: a bejelentett fiók nem létezik, nincs kit
        // felfüggeszteni. Enélkül örökre a moderációs sorban és a vezérlőpult teendői között
        // maradnának. A bejelentő nem kap értesítést - abból kiderülne, hogy a fiókot törölték.
        // Megjegyzés sem kerül rá: a törölt fiók jelentésében nem maradhat szöveg (lásd
        // AccountResidualDataService); a lezárás okát a reviewed_by nélküli "elutasítva" és a
        // törölt bejelentett fiók mutatja.
        DB::table('user_reports')->where('reported_user_id', $userId)
            ->whereIn('status', [ReportStatus::Pending->value, ReportStatus::Reviewed->value])
            ->update([
                'status' => ReportStatus::Dismissed->value,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('user_report_appeals')->where('user_id', $userId)->update([
            'message' => '',
            'admin_response' => null,
        ]);

        // A függő fellebbezés tárgytalan (a felfüggesztett fiók megszűnt) - lezárul, hogy ne
        // várjon admin-döntésre egy nem létező fiók visszaállításáról.
        DB::table('user_report_appeals')->where('user_id', $userId)
            ->where('status', AppealStatus::Pending->value)
            ->update([
                'status' => AppealStatus::Denied->value,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * A user támogatási jegyei (a bejelentkezve és az ugyanezzel az e-mail-címmel vendégként beadottak)
     * a válaszaikkal együtt: a tárgy, a szöveg és a csevegés-átirat személyes adat.
     */
    private function deleteSupportTickets(int $userId, ?string $email): void
    {
        $ticketIds = SupportTicket::where('user_id', $userId)
            ->when($email !== null, fn ($query) => $query->orWhere('guest_email', mb_strtolower($email)))
            ->pluck('id');

        if ($ticketIds->isEmpty()) {
            return;
        }

        SupportTicketReply::whereIn('support_ticket_id', $ticketIds)->delete();
        SupportTicket::whereIn('id', $ticketIds)->delete();
    }

    /**
     * A hibaoldali feliratkozások (App\Models\ErrorSubscription): a fiókhoz kötöttek, és
     * megerősített címnél az ugyanezzel a címmel vendégként (vagy más fiókból, a cím
     * átírásával) beadottak. A user_id-n nincs idegen kulcs, ezért nem törlődnének maguktól.
     */
    private function deleteErrorSubscriptions(int $userId, ?string $email): void
    {
        ErrorSubscription::where('user_id', $userId)
            ->when($email !== null, fn ($query) => $query->orWhere('email', mb_strtolower($email)))
            ->delete();
    }

    private function anonymizedEmail(int $userId): string
    {
        return sprintf('deleted-%d@deleted.local', $userId);
    }
}
