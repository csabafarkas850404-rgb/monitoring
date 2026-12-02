<?php

namespace App\Services;

use App\Enums\AbuseBlocklistReason;
use App\Enums\AbuseSignalKind;
use App\Models\User;
use App\Models\UserAbuseSignal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Egy élő fiókhoz tartozó kártya-/telefon-jelek (user_abuse_signals) kezelése, és
 * ezek összekötése a blocklisttel (lásd AbuseBlocklistService):
 *
 * - record(): a jel mentése; ha a hash egy TILTOTT fiókhoz tartozott, az új fiók
 *   korlátozott állapotba kerül (recordAndEnforce()), admin ellenőrzésre - NEM
 *   automatikus tiltás, mert egy süti/kártya nem biztosan ugyanaz az ember;
 * - felfüggesztéskor a fiók e-mail- és jel-hash-ei tiltás-bejegyzésbe kerülnek,
 *   feloldáskor törlődnek;
 * - törléskor tiltott fióknál tiltás-, vásárlásos fióknál megőrzési idejű
 *   (e-mail és kártya) bejegyzés készül, a fiók jelsorai pedig törlődnek.
 *
 * Telefon-jel a vásárlásos törlésnél SZÁNDÉKOSAN nem kerül a blocklistre (csak a tiltottaknál):
 * egy újraosztott számnál egy ártatlan user önkiszolgáló visszatérítését tiltanánk le miatta.
 * A telefonszám a users táblában él (titkosítva), a fiók törlése kitörli - ezért a hash-t a
 * felfüggesztéskor/törlés előtt, az aktuális számból is képezzük (lásd phoneHashOf()).
 */
class AbuseSignalService
{
    public function __construct(private readonly AbuseBlocklistService $blocklist) {}

    /**
     * Igaz, ha a jel egy aktív, tiltott fiókhoz tartozó bejegyzéssel egyezik,
     * és az admin ezt a jelet ennél a usernél még nem minősítette hamisnak.
     */
    public function record(User $user, AbuseSignalKind $kind, string $value): bool
    {
        $hash = AbuseBlocklistService::hash($kind, $value);

        $signal = UserAbuseSignal::firstOrCreate(
            ['user_id' => $user->id, 'kind' => $kind, 'value_hash' => $hash],
            ['first_seen_at' => now(), 'last_seen_at' => now()],
        );

        if (! $signal->wasRecentlyCreated) {
            $signal->forceFill(['last_seen_at' => now()])->save();
        }

        return $signal->cleared_at === null
            && $this->blocklist->hasActiveHash($kind, $hash, AbuseBlocklistReason::Banned);
    }

    /**
     * Elmenti a jelet, és tiltott jellel való egyezésnél korlátozza a fiókot
     * (UserSafetyService::restrict(): csak új matchet tilt, idempotens).
     * Lazy feloldás: a UserSafetyService maga is használja ezt a szolgáltatást.
     */
    public function recordAndEnforce(User $user, AbuseSignalKind $kind, string $value): void
    {
        if ($this->record($user, $kind, $value)) {
            app(UserSafetyService::class)->restrict($user->id);
        }
    }

    public function blockOnSuspension(User $user): void
    {
        $this->blocklist->blockBanned(AbuseSignalKind::Email, $user->email);

        foreach ($this->signalPairsOf($user) as [$kind, $hash]) {
            $this->blocklist->blockBannedHash($kind, $hash);
        }
    }

    /**
     * A tiltás feloldásakor törli a bejegyzéseket - kivéve azokat a jeleket,
     * amelyeket egy MÁSIK, még felfüggesztett fiók is használ (pl. közös telefonszám).
     */
    public function unblockOnUnsuspension(User $user): void
    {
        $this->blocklist->unblockBanned(AbuseSignalKind::Email, $user->email);

        foreach ($this->signalPairsOf($user) as [$kind, $hash]) {
            $sharedWithSuspendedUser = UserAbuseSignal::where('kind', $kind)
                ->where('value_hash', $hash)
                ->where('user_id', '!=', $user->id)
                ->whereHas('user', fn (Builder $query) => $query->whereNotNull('suspended_at'))
                ->exists();

            if (! $sharedWithSuspendedUser) {
                $this->blocklist->unblockBannedHash($kind, $hash);
            }
        }
    }

    /**
     * A fiók törlése ELŐTT hívandó (utána az e-mail már anonimizált).
     */
    public function rememberOnDeletion(User $user): void
    {
        if ($user->suspended_at !== null) {
            $this->blockOnSuspension($user);
        } elseif ($this->userHadPurchase($user)) {
            $this->blocklist->rememberDeletedWithPurchase(AbuseSignalKind::Email, $user->email);

            foreach ($this->signalsOf($user)->where('kind', AbuseSignalKind::Card) as $signal) {
                $this->blocklist->rememberDeletedWithPurchaseHash($signal->kind, $signal->value_hash);
            }
        }

        UserAbuseSignal::where('user_id', $user->id)->delete();
    }

    /**
     * Mely jelek (e-mail, kártya) egyeznek egy korábbi, vásárlással rendelkező,
     * törölt fiókkal a megőrzési időn belül - az ismételt önkiszolgáló
     * visszatérítés tiltásához és az admin figyelmeztetéséhez.
     *
     * @return list<AbuseSignalKind>
     */
    public function repeatPurchaseSignalKinds(User $user): array
    {
        $kinds = [];

        if ($this->blocklist->hadDeletedAccountWithPurchase(AbuseSignalKind::Email, $user->email)) {
            $kinds[] = AbuseSignalKind::Email;
        }

        $cardMatches = $this->signalsOf($user)
            ->where('kind', AbuseSignalKind::Card)
            ->contains(fn (UserAbuseSignal $signal) => $this->blocklist->hasActiveHash(AbuseSignalKind::Card, $signal->value_hash, AbuseBlocklistReason::DeletedWithPurchase));

        if ($cardMatches) {
            $kinds[] = AbuseSignalKind::Card;
        }

        return $kinds;
    }

    /**
     * Vásárolt-e valaha a fiók (előfizetés vagy kiállított számla).
     */
    public function userHadPurchase(User $user): bool
    {
        return $user->subscriptions()->exists()
            || ($user->billingAccount !== null && $user->billingAccount->invoices()->exists());
    }

    /**
     * A korlátozott (felfüggesztetlen) userek, akiknek legalább egy, az admin által
     * még nem hamisnak minősített jele egyezik egy aktív tiltás-bejegyzéssel - az
     * admin "Jel-egyezések" fülének listája.
     *
     * @return Builder<User>
     */
    public function usersAwaitingSignalReview(): Builder
    {
        return User::query()
            ->whereNotNull('restricted_at')
            ->whereNull('suspended_at')
            ->whereHas('abuseSignals', fn (Builder $signals) => $signals
                ->whereNull('cleared_at')
                ->whereExists(fn ($entries) => $entries
                    ->selectRaw('1')
                    ->from('abuse_blocklist_entries')
                    ->whereColumn('abuse_blocklist_entries.kind', 'user_abuse_signals.kind')
                    ->whereColumn('abuse_blocklist_entries.value_hash', 'user_abuse_signals.value_hash')
                    ->where('abuse_blocklist_entries.reason', AbuseBlocklistReason::Banned->value)
                    ->where(fn ($active) => $active->whereNull('abuse_blocklist_entries.expires_at')->orWhere('abuse_blocklist_entries.expires_at', '>', now()))));
    }

    /**
     * Az admin hamis találatnak minősíti: a user jelei nem korlátoznak újra, a
     * korlátozás feloldódik (ha nincs más függő jelentés).
     */
    public function clearSignalReview(User $user): void
    {
        UserAbuseSignal::where('user_id', $user->id)->whereNull('cleared_at')->update(['cleared_at' => now()]);

        app(UserSafetyService::class)->liftRestrictionIfNoPendingReports($user->id);
    }

    /**
     * Mely jelfajták egyeznek tiltott bejegyzéssel (megjelenítéshez).
     *
     * @return list<AbuseSignalKind>
     */
    public function matchedBannedKinds(User $user): array
    {
        return $this->matchedBannedKindsFor(collect([$user]))[$user->id];
    }

    /**
     * matchedBannedKinds() több userre, két lekérdezéssel (a jelek és a hozzájuk illő aktív
     * tiltott bejegyzések) - a "Jel-egyezések" fül egy lapja korábban userenként és jelenként
     * külön lekérdezést futtatott.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, list<AbuseSignalKind>> user ID => jelfajták
     */
    public function matchedBannedKindsFor(Collection $users): array
    {
        $signals = UserAbuseSignal::whereIn('user_id', $users->pluck('id'))->whereNull('cleared_at')->get();

        $bannedKeys = $this->blocklist->activeKindHashKeys($signals->pluck('value_hash')->unique()->values(), AbuseBlocklistReason::Banned);

        return $users->mapWithKeys(fn (User $user) => [$user->id => $signals
            ->where('user_id', $user->id)
            ->filter(fn (UserAbuseSignal $signal) => isset($bannedKeys[$signal->kind->value.'|'.$signal->value_hash]))
            ->pluck('kind')
            ->unique()
            ->values()
            ->all()])->all();
    }

    /**
     * A fiók jelei [fajta, hash] párokként: a tárolt kártya-/telefon-jelek, plusz a fiók
     * AKTUÁLIS igazolt telefonszáma (akkor is, ha annak jelsora még nem készült, pl. a
     * funkció bevezetése előtt igazolt számnál).
     *
     * @return list<array{0: AbuseSignalKind, 1: string}>
     */
    private function signalPairsOf(User $user): array
    {
        $pairs = $this->signalsOf($user)
            ->map(fn (UserAbuseSignal $signal) => [$signal->kind, $signal->value_hash])
            ->all();

        if ($user->phone !== null && $user->phone !== '') {
            $pairs[] = [AbuseSignalKind::Phone, AbuseBlocklistService::hash(AbuseSignalKind::Phone, $user->phone)];
        }

        return $pairs;
    }

    /**
     * @return Collection<int, UserAbuseSignal>
     */
    private function signalsOf(User $user): Collection
    {
        return UserAbuseSignal::where('user_id', $user->id)->get();
    }
}
