<?php

namespace App\Services;

use App\Contracts\LegalAcceptanceRepository;
use App\Models\DynamoFcmToken;
use App\Models\DynamoPaymentRecord;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Models\UserLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Egy törölt fiók után megmaradt adatok leltára - lásd AccountDeletionService és az admin
 * "Törölt fiók ellenőrzése" oldal (AdminUserController::deletedData()). Minden tárhelyre megmondja, mennyi és milyen formában maradt:
 *
 * - KIND_GONE: a törlés után nem maradhat bent semmi (ha mégis, a sor `ok` értéke hamis);
 * - KIND_ANONYMIZED: a sor megmarad, de a személyes mezőinek üresnek kell lenniük (users, profiles,
 *   bejelentések, fellebbezések);
 * - KIND_RETAINED: szándékosan megmarad (számviteli/jogi megőrzés).
 *
 * A megmaradó rekordok személyes mezői kitakarva jelennek meg, a nyers érték sosem kerül a kimenetre.
 * Nem vizsgálja: az audit-naplót (a RedactUserAuditTrailJob kitakarja), a visszaélés-jelek hash-eit
 * (az APP_KEY nélkül nem keresők vissza) és a Stripe-nél tárolt adatot.
 */
final class AccountResidualDataService
{
    public const KIND_GONE = 'gone';

    public const KIND_ANONYMIZED = 'anonymized';

    public const KIND_RETAINED = 'retained';

    /**
     * @return list<array{store: string, location: string, kind: string, count: int, ok: bool, detail: string}>
     */
    public function inspect(int $userId): array
    {
        $rows = [$this->userRow($userId), $this->profileRow($userId)];

        foreach ([
            [__('admin.deleted_data.store.social_accounts'), 'MySQL social_accounts', fn () => DB::table('social_accounts')->where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.refresh_tokens'), 'MySQL refresh_tokens', fn () => DB::table('refresh_tokens')->where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.user_regions'), 'MySQL user_regions', fn () => DB::table('user_regions')->where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.user_blocks'), 'MySQL user_blocks', fn () => DB::table('user_blocks')->where('blocker_id', $userId)->orWhere('blocked_id', $userId)->count()],
            [__('admin.deleted_data.store.support_tickets'), 'MySQL support_tickets', fn () => DB::table('support_tickets')->where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.error_subscriptions'), 'MySQL error_subscriptions', fn () => DB::table('error_subscriptions')->where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.account_exports'), 'MySQL account_exports (+ S3 account-exports/)', fn () => DB::table('account_exports')->where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.abuse_signals'), 'MySQL user_abuse_signals', fn () => DB::table('user_abuse_signals')->where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.locations'), 'PostgreSQL user_locations', fn () => UserLocation::where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.matches'), 'DynamoDB matches', fn () => DynamoUserMatch::where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.likes'), 'DynamoDB likes', fn () => DynamoUserLike::where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.notifications'), 'DynamoDB notifications', fn () => DynamoUserNotification::where('user_id', $userId)->count()],
            [__('admin.deleted_data.store.fcm_tokens'), 'DynamoDB fcm_tokens', fn () => DynamoFcmToken::where('user_id', $userId)->withIndex('user_id-index')->get()->count()],
        ] as [$store, $location, $counter]) {
            $rows[] = $this->goneRow($store, $location, $counter);
        }

        return [...$rows, ...$this->moderationRows($userId), ...$this->retainedRows($userId)];
    }

    /**
     * @return array{store: string, location: string, kind: string, count: int, ok: bool, detail: string}
     */
    private function userRow(int $userId): array
    {
        $user = User::withTrashed()->find($userId);

        if ($user === null) {
            return $this->row(__('admin.deleted_data.store.user'), 'MySQL users', self::KIND_ANONYMIZED, 0, false, __('admin.deleted_data.detail.user_missing'));
        }

        $leftovers = [];

        if ($user->deleted_at === null) {
            $leftovers[] = __('admin.deleted_data.detail.not_deleted');
        }

        if ($user->email !== sprintf('deleted-%d@deleted.local', $user->id)) {
            $leftovers[] = 'email';
        }

        foreach (['pending_email', 'password', 'remember_token', 'mfa_totp_secret', 'phone', 'phone_hash', 'default_region_code', 'default_country_code', 'temp_region_code'] as $field) {
            if ($user->getRawOriginal($field) !== null) {
                $leftovers[] = $field;
            }
        }

        return $this->row(
            __('admin.deleted_data.store.user'),
            'MySQL users',
            self::KIND_ANONYMIZED,
            1,
            $leftovers === [],
            $leftovers === []
                ? __('admin.deleted_data.detail.user_anonymized', ['email' => $user->email]).($user->stripe_id ? ' '.__('admin.deleted_data.detail.stripe_id_kept') : '')
                : __('admin.deleted_data.detail.user_leftovers', ['fields' => implode(', ', $leftovers)]),
        );
    }

    /**
     * @return array{store: string, location: string, kind: string, count: int, ok: bool, detail: string}
     */
    private function profileRow(int $userId): array
    {
        $profile = DB::table('profiles')->where('user_id', $userId)->first();

        if ($profile === null) {
            return $this->row(__('admin.deleted_data.store.profile'), 'MySQL profiles', self::KIND_ANONYMIZED, 0, true, __('admin.deleted_data.detail.profile_none'));
        }

        $leftovers = collect(['gender', 'birthdate', 'avatar_path', 'illustrated_avatar_key', 'looking_for', 'discover_age_min', 'discover_age_max', 'discover_distance_min_km', 'discover_distance_max_km'])
            ->filter(fn (string $field) => $profile->{$field} !== null)
            ->values();

        return $this->row(
            __('admin.deleted_data.store.profile'),
            'MySQL profiles',
            self::KIND_ANONYMIZED,
            1,
            $leftovers->isEmpty(),
            $leftovers->isEmpty() ? __('admin.deleted_data.detail.profile_ok') : __('admin.deleted_data.detail.profile_leftovers', ['fields' => $leftovers->implode(', ')]),
        );
    }

    /**
     * @param  callable(): int  $counter
     * @return array{store: string, location: string, kind: string, count: int, ok: bool, detail: string}
     */
    private function goneRow(string $store, string $location, callable $counter): array
    {
        try {
            $count = (int) $counter();
        } catch (Throwable $e) {
            return $this->row($store, $location, self::KIND_GONE, 0, false, __('admin.deleted_data.detail.query_failed', ['error' => Str::limit($e->getMessage(), 120)]));
        }

        return $this->row($store, $location, self::KIND_GONE, $count, $count === 0, $count === 0 ? __('admin.deleted_data.detail.gone_none') : __('admin.deleted_data.detail.gone_left'));
    }

    /**
     * A bejelentések és fellebbezések váza megmarad, a személyes tartalmuknak üresnek kell lennie
     * (lásd AccountDeletionService::anonymizeModerationRecords()).
     *
     * @return list<array{store: string, location: string, kind: string, count: int, ok: bool, detail: string}>
     */
    private function moderationRows(int $userId): array
    {
        $reports = DB::table('user_reports')->where('reporter_id', $userId)->orWhere('reported_user_id', $userId)->get();
        $unredacted = $reports->filter(function (object $report) use ($userId) {
            if ((int) $report->reported_user_id === $userId) {
                return $report->description !== null || $report->evidence_snapshot !== null || $report->ai_summary !== null || $report->resolution_note !== null;
            }

            $ownMessages = collect(json_decode((string) $report->evidence_snapshot, true) ?: [])
                ->filter(fn (array $message) => ($message['sender_id'] ?? null) === $userId && ($message['body'] ?? '') !== '');

            return $report->description !== null || $ownMessages->isNotEmpty();
        });

        $appeals = DB::table('user_report_appeals')->where('user_id', $userId)->get();
        $unredactedAppeals = $appeals->filter(fn (object $appeal) => $appeal->message !== '' || $appeal->admin_response !== null);

        return [
            $this->row(
                __('admin.deleted_data.store.reports'),
                'MySQL user_reports',
                self::KIND_ANONYMIZED,
                $reports->count(),
                $unredacted->isEmpty(),
                $unredacted->isEmpty() ? __('admin.deleted_data.detail.reports_ok') : __('admin.deleted_data.detail.reports_left', ['count' => $unredacted->count()]),
            ),
            $this->row(
                __('admin.deleted_data.store.appeals'),
                'MySQL user_report_appeals',
                self::KIND_ANONYMIZED,
                $appeals->count(),
                $unredactedAppeals->isEmpty(),
                $unredactedAppeals->isEmpty() ? __('admin.deleted_data.detail.appeals_ok') : __('admin.deleted_data.detail.appeals_left', ['count' => $unredactedAppeals->count()]),
            ),
        ];
    }

    /**
     * @return list<array{store: string, location: string, kind: string, count: int, ok: bool, detail: string}>
     */
    private function retainedRows(int $userId): array
    {
        $rows = [];

        $billing = DB::table('billing_accounts')->where('user_id', $userId)->first();
        $rows[] = $this->row(
            __('admin.deleted_data.store.billing_account'),
            'MySQL billing_accounts',
            self::KIND_RETAINED,
            $billing ? 1 : 0,
            true,
            $billing ? __('admin.deleted_data.detail.billing_account', ['name' => $this->mask((string) $billing->name)]) : __('admin.deleted_data.detail.gone_none'),
        );

        $invoiceCount = $billing ? DB::table('invoices')->where('billing_account_id', $billing->id)->count() : 0;
        $rows[] = $this->row(__('admin.deleted_data.store.invoices'), 'MySQL invoices', self::KIND_RETAINED, $invoiceCount, true, __('admin.deleted_data.detail.accounting'));

        foreach ([
            ['refunds', 'MySQL refunds', 'user_id', 'refunds'],
            ['withdrawals', 'MySQL withdrawal_requests', 'user_id', 'withdrawal_requests'],
            ['subscriptions', 'MySQL subscriptions', 'user_id', 'subscriptions'],
        ] as [$store, $location, $column, $table]) {
            $rows[] = $this->row(__('admin.deleted_data.store.'.$store), $location, self::KIND_RETAINED, DB::table($table)->where($column, $userId)->count(), true, __('admin.deleted_data.detail.retained_record'));
        }

        try {
            $legal = app(LegalAcceptanceRepository::class)->getHistoryForUser($userId);
            $rows[] = $this->row(__('admin.deleted_data.store.legal_acceptances'), 'legal_acceptances (MySQL / DynamoDB)', self::KIND_RETAINED, count($legal), true, __('admin.deleted_data.detail.legal'));
        } catch (Throwable $e) {
            $rows[] = $this->row(__('admin.deleted_data.store.legal_acceptances'), 'legal_acceptances', self::KIND_RETAINED, 0, false, __('admin.deleted_data.detail.query_failed', ['error' => Str::limit($e->getMessage(), 120)]));
        }

        try {
            $payments = DynamoPaymentRecord::where('user_id', $userId)->get()->count();
            $rows[] = $this->row(__('admin.deleted_data.store.payments'), 'DynamoDB payments', self::KIND_RETAINED, $payments, true, __('admin.deleted_data.detail.accounting'));
        } catch (Throwable $e) {
            $rows[] = $this->row(__('admin.deleted_data.store.payments'), 'DynamoDB payments', self::KIND_RETAINED, 0, false, __('admin.deleted_data.detail.query_failed', ['error' => Str::limit($e->getMessage(), 120)]));
        }

        return $rows;
    }

    /**
     * Az első és az utolsó karakter marad, a közepe csillag - hogy felismerhető legyen, de ne olvasható.
     */
    private function mask(string $value): string
    {
        return $value === '' ? '' : Str::mask($value, '*', 1, max(0, mb_strlen($value) - 2));
    }

    /**
     * @return array{store: string, location: string, kind: string, count: int, ok: bool, detail: string}
     */
    private function row(string $store, string $location, string $kind, int $count, bool $ok, string $detail): array
    {
        return ['store' => $store, 'location' => $location, 'kind' => $kind, 'count' => $count, 'ok' => $ok, 'detail' => $detail];
    }
}
