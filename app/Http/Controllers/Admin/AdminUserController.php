<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Gender;
use App\Enums\LoginMethod;
use App\Enums\Role;
use App\Exceptions\AccountDeletionInProgressException;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\LegalCountry;
use App\Models\Profile;
use App\Models\User;
use App\Rules\AdultBirthdate;
use App\Services\AccountDeletionService;
use App\Services\AccountResidualDataService;
use App\Services\UserCacheClearingService;
use App\Support\AuditContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Stripe\Exception\ApiErrorException;
use Throwable;

/**
 * Egy konkrét felhasználó keresése (email vagy ID alapján) és a rajta
 * végezhető admin műveletek: a users+profiles adatainak megjelenítése,
 * fiók törlése (a self-service AccountDeletionService-en keresztül, lásd
 * AccountController::destroy() ugyanezt a mintát), email-cím aktiválása és
 * aktiváló/jelszó-emlékeztető email újraküldése, role-váltás, valamint
 * átjelentkezés a user nevében - lásd App\Http\Controllers\
 * ImpersonateController a visszaváltásért.
 *
 * A route-csoport middleware-je (routes/web.php, admin.permission:users)
 * adja a jogosultságot - Superadmin ÉS UserAdmin éri el (lásd
 * config/admin-roles.php) -, ezért itt SZÁNDÉKOSAN nincs saját
 * konstruktor-middleware: egy itteni ->middleware(['auth','admin']) a
 * sima EnsureUserIsAdmin-t hívná, ami superadmin-only-ra szűkítené vissza
 * ezt a controllert, felülírva a route-csoport tágabb jogosultságát.
 */
class AdminUserController extends Controller
{
    use DispatchesAuthAudit;

    /**
     * A keresés legfeljebb ennyi jelöltet listáz (lásd User::searchByEmailOrId()) - ennél több
     * találatnál az admin pontosítson.
     */
    private const int SEARCH_CANDIDATE_LIMIT = 20;

    /**
     * Egyetlen találatnál a fiók adatai és műveletei jelennek meg; több találatnál csak egy
     * jelöltlista (ID-re mutató linkekkel), hogy a műveleti gombok mindig egy egyértelműen
     * kiválasztott fiókra vonatkozzanak.
     */
    public function index(Request $request): View
    {
        $userQuery = trim((string) $request->query('user_query', ''));
        $candidates = $userQuery !== '' ? User::searchByEmailOrId($userQuery, self::SEARCH_CANDIDATE_LIMIT + 1) : collect();

        return view('admin.users.index', [
            'userQuery' => $userQuery,
            'foundUser' => $candidates->count() === 1 ? $candidates->first()->load('profile') : null,
            'candidates' => $candidates->count() > 1 ? $candidates->take(self::SEARCH_CANDIDATE_LIMIT) : collect(),
            'candidatesTruncated' => $candidates->count() > self::SEARCH_CANDIDATE_LIMIT,
        ]);
    }

    /**
     * Egy törölt fiók után megmaradt adatok tárhelyenként (lásd AccountResidualDataService). A törölt
     * fiók e-mail-címe anonimizált, ezért azonosító (ID) vagy az anonimizált cím alapján keres; a
     * soft-delete-elt sort is megtalálja (withTrashed).
     */
    public function deletedData(Request $request, AccountResidualDataService $residualData): View
    {
        $userQuery = trim((string) $request->query('user_query', ''));
        $foundUser = null;
        $rows = [];

        if ($userQuery !== '') {
            $foundUser = ctype_digit($userQuery)
                ? User::withTrashed()->find((int) $userQuery)
                : User::withTrashed()->where('email', mb_strtolower($userQuery))->first();

            $rows = $foundUser ? $residualData->inspect($foundUser->id) : [];
        }

        return view('admin.users.deleted-data', [
            'userQuery' => $userQuery,
            'foundUser' => $foundUser,
            'rows' => $rows,
            'problemCount' => count(array_filter($rows, fn (array $row) => ! $row['ok'])),
        ]);
    }

    /**
     * Kézi fiók-létrehozás ügyfélszolgálati céllal (pl. telefonon/emailben
     * intézett regisztráció) - a nyilvános regisztrációval (lásd
     * RegisterController::create()) ellentétben SZÁNDÉKOSAN nem kér/rögzít
     * jogi elfogadást (accepted_compliance üresen marad): a userre - amint
     * először ténylegesen belép a jelszó-emlékeztető linkkel - ugyanúgy
     * érvényes lesz az EnsureLegalCompliance middleware, mint bármely
     * meglévő userre új dokumentum-verzió publikálásakor, tehát a
     * checkpoint-oldalon saját maga fogadja el a dokumentumokat, nem az
     * admin teszi ezt meg helyette (ez jogilag is helyesebb).
     *
     * Jelszót nem kér be az admin - egy véletlenszerű, sosem közölt jelszó
     * kerül mentésre, majd a Password::sendResetLink() jelszó-emlékeztető
     * emailt küld, amivel a user saját maga állíthat be egyet (lásd
     * sendPasswordReset() ugyanezt a mechanizmust egy meglévő userre).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'country_code' => ['required', 'string', 'exists:legal_countries,code'],
            'create_profile' => ['nullable', 'boolean'],
            'gender' => ['required_if:create_profile,1', 'nullable', Rule::enum(Gender::class)],
            'birthdate' => ['nullable', 'date', new AdultBirthdate($request->input('country_code'))],
        ]);

        $regionCode = LegalCountry::getRegionsForCountries()[$validated['country_code']];

        $user = DB::transaction(function () use ($validated, $regionCode, $request): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make(Str::random(40)),
                'locale' => app()->getLocale(),
                'default_region_code' => $regionCode,
                'default_country_code' => $validated['country_code'],
                'temp_region_code' => $regionCode,
                // A user maga még nem erősítette meg az email címét, de ő maga
                // (nem az admin) fogja a jelszó-emlékeztető linket megnyitni,
                // ami ugyanúgy bizonyítja a postafiókhoz való hozzáférést, mint
                // egy email-megerősítő link - lásd activate() ugyanezt a
                // logikát egy meglévő userre alkalmazva.
                'email_verified_at' => now(),
            ]);

            if ($request->boolean('create_profile')) {
                Profile::create([
                    'user_id' => $user->id,
                    'gender' => $validated['gender'],
                    'birthdate' => $validated['birthdate'] ?? null,
                ]);
            }

            return $user;
        });

        // A commit UTÁN: egy visszagördült létrehozás után nem mehet ki jelszó-emlékeztető.
        Password::sendResetLink(['email' => $user->email]);

        return redirect()->route('admin.users.index', ['user_query' => $user->email])
            ->with('success', __('admin.users.created'));
    }

    /**
     * Aktiválatlan fiókot bárki létrehozhat idegen e-mail-címre, és az aktiválás a fiókot
     * (a regisztráló belépési módjaival együtt) végleg átadja - ezért az admin kifejezetten
     * megerősíti, hogy a cím tulajdonosát ellenőrizte (lásd UnverifiedAccountClaimService,
     * ami csak aktiválatlan fiókon tud átvenni). Az aktiválás auditálva van.
     */
    public function activate(Request $request, User $user): RedirectResponse
    {
        $back = $this->backToUser($user);

        if ($user->email_verified_at) {
            return $back->with('info', __('admin.users.already_verified'));
        }

        $request->validate(['confirm_email_ownership' => ['accepted']]);

        $user->forceFill(['email_verified_at' => now()])->save();

        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $user->id,
            event: 'admin_email_activated',
            userId: Auth::id(),
            ipAddress: $request->ip(),
        );

        return $back->with('success', __('admin.users.activated'));
    }

    public function sendVerification(User $user): RedirectResponse
    {
        $back = $this->backToUser($user);

        if ($user->email_verified_at) {
            return $back->with('info', __('admin.users.already_verified'));
        }

        $user->sendEmailVerificationNotification();

        return $back->with('success', __('admin.users.verification_sent'));
    }

    public function sendPasswordReset(User $user): RedirectResponse
    {
        Password::sendResetLink(['email' => $user->email]);

        return $this->backToUser($user)->with('success', __('admin.users.password_reset_sent'));
    }

    /**
     * Az admin saját munkamenetét "cseréli le" a megtalált user
     * munkamenetére - az eredeti admin ID-t a session-be teszi (lásd
     * ImpersonateController::stop()), hogy onnan bármikor visszaválthasson.
     */
    public function impersonate(Request $request, User $user): RedirectResponse
    {
        if ($user->id === Auth::id()) {
            return $this->backToUser($user)->with('error', __('admin.users.cannot_impersonate_self'));
        }

        if ($denied = $this->denyIfPrivileged($user)) {
            return $denied;
        }

        // Az átjelentkezés nem a user bejelentkezése: külön eseményként, az
        // admin nevében kerül az audit naplóba (a LogSuccessfulLogin a vele
        // járó Login eseményt kihagyja). Az átjelentkezés alatti minden
        // audit-bejegyzés impersonator_id-t kap (lásd App\Support\AuditContext).
        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $user->id,
            event: 'impersonation_started',
            userId: Auth::id(),
            ipAddress: $request->ip(),
        );

        $request->session()->put(AuditContext::IMPERSONATOR_SESSION_KEY, Auth::id());
        app(AuditContext::class)->loggingInWith(LoginMethod::Impersonation);
        Auth::login($user);

        // Az admin korábbi password.confirm megerősítése ne járjon át a
        // megszemélyesített user fiókjára (e-mail-/jelszócsere).
        $request->session()->forget('auth.password_confirmed_at');

        return redirect()->route('home')->with('info', __('admin.users.impersonating', ['name' => $user->name]));
    }

    /**
     * Bárki role-ját átállíthatja egy Superadmin vagy UserAdmin (lásd a
     * route-csoport admin.permission:users middleware-jét) - önmaga
     * role-ját viszont senki nem módosíthatja innen, hogy egy admin ne
     * tudja véletlenül kizárni saját magát az admin felületről.
     */
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        if ($user->id === Auth::id()) {
            return $this->backToUser($user)->with('error', __('admin.users.cannot_change_own_role'));
        }

        $actorRole = Auth::user()->role;

        $validated = $request->validate([
            'role' => ['required', Rule::enum(Role::class)],
        ]);

        $newRole = Role::from((int) $validated['role']);

        // Jogosultság-emelés ellen: a UserAdmin nem léptethet elő senkit
        // (önmagát vagy egy általa létrehozott fiókot sem) Superadminná /
        // BillingAdminná, és nem módosíthatja egy Superadmin/BillingAdmin
        // szerepkörét - lásd Role::assignableRoles(), canChangeRoleOf().
        if (! $actorRole->canChangeRoleOf($user->role) || ! in_array($newRole, $actorRole->assignableRoles(), true)) {
            return $this->backToUser($user)->with('error', __('admin.users.cannot_manage_privileged'));
        }

        $user->role = $newRole;
        $user->save();

        return $this->backToUser($user)->with('success', __('admin.users.role_updated'));
    }

    public function clearCache(User $user, UserCacheClearingService $userCacheClearingService): RedirectResponse
    {
        $userCacheClearingService->clear($user);

        return $this->backToUser($user)->with('success', __('admin.users.cache_cleared'));
    }

    public function destroy(User $user, AccountDeletionService $accountDeletionService): RedirectResponse
    {
        if ($user->id === Auth::id()) {
            return $this->backToUser($user)->with('error', __('admin.users.cannot_delete_self'));
        }

        if ($denied = $this->denyIfPrivileged($user)) {
            return $denied;
        }

        try {
            $accountDeletionService->deleteAccount($user);
        } catch (AccountDeletionInProgressException) {
            return $this->backToUser($user)->with('error', __('admin.users.delete_in_progress'));
        } catch (ApiErrorException $e) {
            report($e);

            return $this->backToUser($user)->with('error', __('admin.users.delete_failed_subscription'));
        } catch (Throwable $e) {
            report($e);

            return $this->backToUser($user)->with('error', __('admin.users.delete_failed_unexpected'));
        }

        // A törlés eredménye azonnal ellenőrizhető: a "Törölt fiók ellenőrzése" oldalra visz (lásd deletedData()).
        return redirect()->route('admin.users.deleted-data', ['user_query' => $user->id])->with('success', __('admin.users.deleted'));
    }

    /**
     * Admin jogú (nem Regular) fiókba átjelentkezni, illetve azt törölni
     * csak Superadmin tud - lásd Role::canManageAccountOf().
     */
    private function denyIfPrivileged(User $target): ?RedirectResponse
    {
        if (Auth::user()->role->canManageAccountOf($target->role)) {
            return null;
        }

        return $this->backToUser($target)->with('error', __('admin.users.cannot_manage_privileged'));
    }

    /**
     * A user email-jével (mint user_query-vel) visszairányít a keresési
     * eredményhez, hogy egy művelet után az admin ugyanazt a találatot lássa
     * viszont (frissült adatokkal), ne kelljen újra rákeresnie.
     */
    private function backToUser(User $user): RedirectResponse
    {
        return redirect()->route('admin.users.index', ['user_query' => $user->email]);
    }
}
