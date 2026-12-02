<?php

namespace App\Services;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserReport;
use App\Support\BatchedCacheForget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

class UserSafetyService
{
    /**
     * A mayReport() által beolvasott match-sorok ("{jelentő}:{jelentett}" =>
     * sor vagy null), hogy az utána hívott report() ne olvassa be újra.
     *
     * @var array<string, ?DynamoUserMatch>
     */
    private array $matchesSeen = [];

    public function __construct(
        private readonly ModerationEvidenceService $moderationEvidenceService,
        private readonly UserLocationService $userLocationService,
        private readonly PresenceService $presenceService,
        private readonly AbuseSignalService $abuseSignalService,
        private readonly SuspensionBillingService $suspensionBilling,
    ) {}

    /**
     * Egy user letiltása - idempotens (ha már le van tiltva, nem hoz létre
     * duplikált sort). A letiltással a köztük lévő match is megszűnik
     * (mindkét oldali DynamoUserMatch sor és a beszélgetés üzenetei is
     * törlődnek, lásd DynamoUserMatch::dissolveBetween()), hogy a letiltott user
     * ne maradjon bent a match-listában/beszélgetésekben - lásd
     * ChatService::sendMessage() és MatchesService::createMatch(), amik
     * ezután már nem engednek köztük új üzenetet/matchet sem.
     */
    public function block(int $blockerId, int $blockedId): void
    {
        if ($blockerId === $blockedId) {
            throw new InvalidArgumentException('A felhasználó nem tilthatja le saját magát.');
        }

        UserBlock::firstOrCreate([
            'blocker_id' => $blockerId,
            'blocked_id' => $blockedId,
        ]);
        $this->forgetBlockedUserIds($blockerId, $blockedId);

        DynamoUserMatch::dissolveBetween($blockerId, $blockedId);
        // A letiltott user a már élő websocket-feliratkozásán keresztül se
        // láthassa tovább a letiltó online-státuszát.
        $this->presenceService->revokeMutualWatch($blockerId, $blockedId);
    }

    /**
     * Letiltás visszavonása. Az ehhez tartozó matchet szándékosan NEM
     * állítja vissza - ha a két user újra egymásra talál, az a rendes
     * match-folyamaton keresztül történik.
     */
    public function unblock(int $blockerId, int $blockedId): void
    {
        UserBlock::where('blocker_id', $blockerId)
            ->where('blocked_id', $blockedId)
            ->delete();
        $this->forgetBlockedUserIds($blockerId, $blockedId);
    }

    /**
     * A $blockerId által letiltott userek (a legutóbbi tiltás elöl), a
     * partner profiljával - a webes "Letiltott felhasználók" oldal (lapozva)
     * és az API (kurzoros lapozással) közös lekérdezése. A törölt fiókokat nem
     * listázzuk: azokkal úgysem jöhet létre újra kapcsolat. A (created_at,
     * blocked_id) szerinti rendezés egyértelmű (a kurzoros lapozáshoz kell: egy
     * letiltónál a blocked_id egyedi), és a tiltások létrehozási sorrendjét követi.
     *
     * @return Builder<UserBlock>
     */
    public function blockedUsersQuery(int $blockerId): Builder
    {
        return UserBlock::where('blocker_id', $blockerId)
            ->whereHas('blocked')
            ->with('blocked.profile')
            ->orderByDesc('created_at')
            ->orderByDesc('blocked_id');
    }

    /**
     * Egy törölt fiók MINDEN tiltása (a saját tiltásai és a rá vonatkozók is): a sorok törlése és
     * az érintett tiltási listák cache-ének ürítése - lásd AccountDeletionService::deleteAccount().
     */
    public function removeBlocksOf(int $userId): void
    {
        $blocks = UserBlock::where('blocker_id', $userId)->orWhere('blocked_id', $userId)->get(['blocker_id', 'blocked_id']);

        UserBlock::where('blocker_id', $userId)->orWhere('blocked_id', $userId)->delete();

        foreach ($blocks->flatMap(fn (UserBlock $block) => [$block->blocker_id, $block->blocked_id])->push($userId)->unique() as $id) {
            Cache::memo()->forget(self::blockedUserIdsCacheKey((int) $id));
        }
    }

    /**
     * Bármelyik irányban fennálló letiltás - ha A letiltotta B-t, vagy B
     * letiltotta A-t, a kettejük közti interakció (üzenetküldés, match)
     * egyaránt tiltott. A cache-elt blockedUserIds()-ból dönt: a
     * ChatService::sendMessage() minden üzenetnél hívja, így ez üzenetenként
     * egy MySQL-lekérdezés helyett egy cache-olvasás.
     */
    public function isBlocked(int $userIdA, int $userIdB): bool
    {
        return $this->blockedUserIds($userIdA)->contains($userIdB);
    }

    /**
     * Minden userId, akivel $userId bármelyik irányban letiltás-kapcsolatban
     * áll - EGYETLEN lekérdezéssel, egy candidate-lista tömeges szűréséhez
     * (lásd DiscoverController::list()), ahelyett hogy isBlocked()-et
     * hívnánk candidate-enként (ez volt az egyik oka annak, hogy a
     * /discover oldal userszám-arányosan egyre lassabb lett - lásd ott a
     * teljesítmény-vizsgálat eredményét). Az így kapott ID-halmazt a hívó
     * egyszerre vonja ki a jelöltlistából.
     *
     * Cache-elve (a block()/unblock() eldobja mindkét fél kulcsát). A 10
     * perces TTL a régiónkénti cache miatt kell: multi-region deploynál a
     * másik régió cache-ét a letiltás nem dobja el - ott legfeljebb ennyi
     * ideig látszhat még a letiltó a Discoverben (üzenni akkor sem tud, mert
     * a letiltás a matchet is megszünteti).
     *
     * @return Collection<int, int>
     */
    public function blockedUserIds(int $userId): Collection
    {
        /** @var list<int> $blockedUserIds */
        $blockedUserIds = Cache::memo()->remember(self::blockedUserIdsCacheKey($userId), now()->addMinutes(10), fn () => UserBlock::where('blocker_id', $userId)
            ->orWhere('blocked_id', $userId)
            ->get(['blocker_id', 'blocked_id'])
            ->flatMap(fn (UserBlock $block) => [$block->blocker_id, $block->blocked_id])
            ->reject(fn (int $id) => $id === $userId)
            ->unique()
            ->values()
            ->all());

        return collect($blockedUserIds);
    }

    /**
     * A blockedUserIds() cache-ének eldobása mindkét érintett usernél - a
     * user_blocks táblát csak a block()/unblock() írja.
     */
    private function forgetBlockedUserIds(int $userIdA, int $userIdB): void
    {
        BatchedCacheForget::keys(self::blockedUserIdsCacheKey($userIdA), self::blockedUserIdsCacheKey($userIdB));
    }

    public static function blockedUserIdsCacheKey(int $userId): string
    {
        return "user_blocks:{$userId}";
    }

    /**
     * Bejelentheti-e $reporterId a $reportedUserId-t: csak akkor, ha a
     * jelentő ténylegesen találkozhatott vele az appban - matchelt vele,
     * vagy a jelentett a jelentő Discover-körzetében van (ott megjelenhetett,
     * lásd UserLocationService::isWithinRadius()).
     *
     * Enélkül bárki bármelyik user-ID-t bejelenthette volna, és a "kiskorú"
     * ok azonnali korlátozást vált ki (lásd maybeAutoRestrict()) - egy
     * szkript az ID-kon végigmenve az egész userbázist korlátozhatta volna.
     *
     * A Discoverben megjelent userek listáját szándékosan NEM tároljuk
     * (hívásonként akár config('location.discover_max_candidates') ID,
     * userenként több ezer elem a Redisben) - a körzet-ellenőrzés ugyanazt
     * a kérdést tárolás nélkül, egy indexelt lekérdezéssel válaszolja meg.
     * A match-ellenőrzés az olcsóbb (egy eventually consistent GetItem),
     * ezért az fut előbb.
     */
    public function mayReport(int $reporterId, int $reportedUserId): bool
    {
        $match = $this->matchesSeen["{$reporterId}:{$reportedUserId}"] = DynamoUserMatch::findEventuallyConsistent($reporterId, $reportedUserId);

        if ($match !== null) {
            return true;
        }

        return $this->userLocationService->isWithinRadius(
            $reporterId,
            $reportedUserId,
            (float) config('location.discover_radius_km'),
        );
    }

    /**
     * Egy user bejelentése. Nem idempotens (ugyanaz a user ugyanazt a
     * másikat többször, akár eltérő indokkal is bejelentheti) - minden
     * bejelentés önálló, "pending" státuszú sor, amit a support/admin bírál
     * el (lásd ReportStatus).
     *
     * Két mellékhatása van, MIELŐTT a control visszatér a hívóhoz - mindkettő
     * szándékosan szinkron, ugyanebben a requestben:
     * 1. Bizonyíték-mentés (lásd ModerationEvidenceService) - a chat
     *    üzenetek 1 órás TTL-je miatt ezt nem lehet késleltetett job-ba
     *    tenni, mire lefutna, a bizonyíték már elveszhetne.
     * 2. Auto-korlátozás (lásd maybeAutoRestrict()) - a "kiskorú" jelzés
     *    azonnal, más ok esetén küszöbérték (különböző jelentők száma egy
     *    időablakban) alapján.
     *
     * Az AI-priorizálást (App\Jobs\TriageUserReportJob) SZÁNDÉKOSAN NEM ez
     * indítja el automatikusan - az admin a jelentés részletei oldalon
     * (admin.reports.show) egy gombbal indítja, lásd App\Http\Controllers\
     * Admin\AdminReportController::triage().
     */
    public function report(int $reporterId, int $reportedUserId, ReportReason $reason, ?string $description = null): UserReport
    {
        if ($reporterId === $reportedUserId) {
            throw new InvalidArgumentException('A felhasználó nem jelentheti be saját magát.');
        }

        // Nem töltünk be teljes User modellt (a users tábla felesleges
        // terhelése lenne) - a snapshotConversation() csak az ID-kat
        // használja, az érvényességet pedig a user_reports FK-constraint
        // (reporter_id/reported_user_id -> users.id) garantálja: egy nem
        // létező ID esetén a lenti create() dob majd hibát.
        $report = UserReport::create([
            'reporter_id' => $reporterId,
            'reported_user_id' => $reportedUserId,
            'reason' => $reason,
            'description' => $description,
            // A mayReport() ebben a kérésben már beolvasta a match-sort - a
            // bizonyíték-mentés nem olvassa be újra.
            'evidence_snapshot' => $this->moderationEvidenceService->snapshotConversation(
                $reporterId,
                $reportedUserId,
                array_key_exists("{$reporterId}:{$reportedUserId}", $this->matchesSeen) ? $this->matchesSeen["{$reporterId}:{$reportedUserId}"] : false,
            ),
        ]);

        $this->maybeAutoRestrict($reason, $reportedUserId);

        return $report;
    }

    /**
     * "Kiskorú" jelzésnél AZONNAL (első jelentésre) korlátoz - ez jogilag
     * kiemelt súlyú kategória, nem várhat a többi ok küszöbértékére. Minden
     * más oknál csak akkor, ha a jelentett usert legalább
     * config('moderation.auto_restrict_threshold') KÜLÖNBÖZŐ jelentő
     * jelentette be az elmúlt config('moderation.auto_restrict_window_days')
     * napban - a "különböző jelentő" feltétel véd az ellen, hogy egyetlen
     * rosszindulatú jelentő tömegesen jelentve auto-korlátozást tudjon
     * kiváltani.
     */
    private function maybeAutoRestrict(ReportReason $reason, int $reportedUserId): void
    {
        if ($reason === ReportReason::Underage) {
            $this->restrict($reportedUserId);

            return;
        }

        // A már elutasított (Dismissed - "nincs szabályszegés") jelentések
        // nem számítanak bele a küszöbértékbe, különben egy régen alaptalannak
        // bizonyult jelentés örökre "terhelné" a usert egy teljesen független,
        // jövőbeli jelentéssel szemben.
        $distinctReporterCount = UserReport::where('reported_user_id', $reportedUserId)
            ->where('status', '!=', ReportStatus::Dismissed->value)
            ->where('created_at', '>=', Carbon::now()->subDays((int) config('moderation.auto_restrict_window_days')))
            ->distinct('reporter_id')
            ->count('reporter_id');

        if ($distinctReporterCount >= (int) config('moderation.auto_restrict_threshold')) {
            $this->restrict($reportedUserId);
        }
    }

    /**
     * "Pending review" korlátozás - csak új lájkot és matchet tilt (lásd
     * MatchesService::likeUser()/createMatchForUser()), a meglévő beszélgetéseket
     * nem érinti. Idempotens: már korlátozott vagy felfüggesztett userre
     * nem csinál semmit.
     */
    public function restrict(int $userId): void
    {
        $user = User::findOrFail($userId);

        if ($user->restricted_at || $user->suspended_at) {
            return;
        }

        $user->forceFill(['restricted_at' => now()])->save();
    }

    /**
     * Igaz, ha a megadott userek BÁRMELYIKE korlátozás alatt áll - egyetlen
     * friss lekérdezéssel. Szándékosan nem a cache-elt userből
     * (User::findCached()): jogosultsági döntés, lásd ott.
     */
    public function isAnyRestricted(int ...$userIds): bool
    {
        return User::whereKey($userIds)->whereNotNull('restricted_at')->exists();
    }

    /**
     * Ha egy jelentést elutasítanak (nincs szabályszegés - lásd
     * AdminReportController::dismiss()), a korlátozást csak akkor oldjuk
     * fel, ha a jelentett user ellen NINCS más, még elbírálatlan jelentés -
     * ha van, azt előbb meg kell nézni, mielőtt visszakapná a normál
     * hozzáférést.
     */
    public function liftRestrictionIfNoPendingReports(int $userId): void
    {
        $hasPendingReports = UserReport::where('reported_user_id', $userId)
            ->whereIn('status', [ReportStatus::Pending->value, ReportStatus::Reviewed->value])
            ->exists();

        if (! $hasPendingReports) {
            // Szándékosan PÉLDÁNYON keresztüli forceFill()+save() (nem
            // User::whereKey($userId)->update([...]) query builder hívás) -
            // az utóbbi NEM váltja ki a User::booted() saved() eseményét,
            // tehát a cache-auth-user cache-bejegyzés (és a user_name_cache)
            // stale maradna, amíg a TTL le nem jár. forceFill() kell (nem
            // update()/fill()), mert a restricted_at szándékosan nincs a
            // User $fillable listáján (lásd restrict()/suspend() ugyanezt
            // a mintát).
            User::whereKey($userId)->first()?->forceFill(['restricted_at' => null])->save();
        }
    }

    /**
     * Admin döntés utáni teljes fiók-zárolás (lásd
     * App\Http\Middleware\EnsureAccountNotSuspended) - a restrict()-tel
     * ellentétben minden authentikált oldalról kizár. A restricted_at-et
     * törli (a suspension felülírja a "pending review" állapotot).
     */
    public function suspend(UserReport $report, string $reason): void
    {
        $report->reportedUser->forceFill([
            'restricted_at' => null,
            'suspended_at' => now(),
            'suspension_reason' => $reason,
            'suspended_by_report_id' => $report->id,
        ])->save();

        // A felfüggesztett user törlés + újraregisztráció útján ne kerülhesse
        // meg a tiltást - lásd AbuseSignalService.
        $this->abuseSignalService->blockOnSuspension($report->reportedUser);

        // Felfüggesztés alatt nem terheljük a usert (lásd SuspensionBillingService).
        $this->suspensionBilling->pauseBilling($report->reportedUser);

        $this->forgetPartnersUnreadCounts($report->reportedUser->id);
    }

    /**
     * Fellebbezés jóváhagyásakor hívandó - visszaállítja a normál
     * hozzáférést.
     */
    public function unsuspend(int $userId): void
    {
        // Lásd liftRestrictionIfNoPendingReports() docblockja - PÉLDÁNYON
        // keresztüli forceFill()+save() kell (nem update()/fill(), mert
        // ezek a mezők szándékosan nincsenek a User $fillable listáján),
        // hogy a User::booted() cache-invalidáló hookja lefusson. Enélkül a
        // felfüggesztést (suspended_at) az EnsureAccountNotSuspended
        // middleware a cache-elt (még felfüggesztett) állapot alapján akár
        // 24 óráig tovább érvényesítené egy már ténylegesen feloldott usernél.
        $user = User::whereKey($userId)->first();

        $user?->forceFill([
            'suspended_at' => null,
            'suspension_reason' => null,
            'suspended_by_report_id' => null,
        ])->save();

        if ($user) {
            $this->abuseSignalService->unblockOnUnsuspension($user);
            $this->suspensionBilling->resumeBilling($user);
            $this->forgetPartnersUnreadCounts($user->id);
        }
    }

    /**
     * A felfüggesztett user üzenetei a partnerei olvasatlan-számlálójában nem
     * számítanak (lásd ChatService::forgetUnreadCountCacheOfPartners()) - a
     * felfüggesztés/feloldás után a partnerek cache-elt számlálója újraszámol.
     * A ChatService konstruktorban nem kérhető (ő maga is ezt a service-t
     * kéri), ezért a containerből oldjuk fel, mint az AbuseSignalService ezt.
     * Egy Redis-hiba a már elmentett felfüggesztést nem akaszthatja meg: a
     * számláló legkésőbb a lejártakor úgyis újraszámol.
     */
    private function forgetPartnersUnreadCounts(int $userId): void
    {
        try {
            app(ChatService::class)->forgetUnreadCountCacheOfPartners($userId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
