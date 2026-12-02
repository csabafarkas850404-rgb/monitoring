<?php

namespace App\Support;

use App\Enums\LoginMethod;
use Illuminate\Log\Context\Repository as ContextRepository;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Az audit-bejegyzések "ki, honnan, hogyan" mezői (lásd App\Jobs\
 * RecordHybridAuditLogJob) egy helyen, hogy minden auditáló hely
 * (HasQueuedAudits, auth-listenerek, explicit audit-események) ugyanazt
 * rögzítse:
 *
 * - source: hol futott a változás - "web:{route}", "api:{route}",
 *   "console:{parancs}" vagy "queue:{job osztály}".
 * - trace_id: kérésenként (és artisan parancsonként) egy UUID a Laravel
 *   Context-ben. A queue-ba tett jobok payloadjával együtt utazik, így egy
 *   kérés és az általa indított jobok audit-bejegyzései (és logsorai)
 *   összekapcsolhatók.
 * - user_id, ip_address, user_agent, impersonator_id: HTTP-kérésben a
 *   kérésből; queue jobban a jobot indító kérésé (rejtett Context-mezőként
 *   utazik a job payloadjában, a logokba nem kerül). Enélkül egy jobban
 *   történt módosításnál a user_id null, az IP pedig a konzol 127.0.0.1-e
 *   lenne.
 *
 * Singleton: az állapotát (aktuális route, parancs, job, belépési mód) az
 * AppServiceProvider-ben bekötött események frissítik.
 */
final class AuditContext
{
    public const string TRACE_ID_KEY = 'trace_id';

    /**
     * Admin átjelentkezésekor a session-be tett eredeti admin ID - lásd
     * AdminUserController::impersonate().
     */
    public const string IMPERSONATOR_SESSION_KEY = 'impersonator_id';

    private const string ORIGIN_KEY = 'audit_origin';

    private const int USER_AGENT_MAX_LENGTH = 512;

    private ?string $routeSource = null;

    /** @var list<string> */
    private array $commands = [];

    /** @var list<string> */
    private array $jobs = [];

    /** @var array{method: LoginMethod, provider: ?string}|null */
    private ?array $pendingLogin = null;

    public function routeMatched(Route $route): void
    {
        $channel = in_array('api', $route->gatherMiddleware(), true) ? 'api' : 'web';
        $this->routeSource = $channel.':'.($route->getName() ?? $route->uri());

        // Kérésenként új azonosító - a tesztekben egy folyamat több kérést is
        // kiszolgál, ezért felülírjuk, nem csak hiányzáskor adjuk hozzá.
        Context::add(self::TRACE_ID_KEY, (string) Str::uuid());
    }

    public function requestHandled(): void
    {
        $this->routeSource = null;
        $this->pendingLogin = null;
    }

    public function commandStarting(?string $command): void
    {
        $this->commands[] = $command ?? 'unknown';
        $this->ensureTraceId();
    }

    public function commandFinished(): void
    {
        array_pop($this->commands);
    }

    public function jobStarted(string $job): void
    {
        $this->jobs[] = $job;
        $this->ensureTraceId();
    }

    public function jobFinished(): void
    {
        array_pop($this->jobs);
    }

    /**
     * Az Auth::login() (vagy a Login esemény) ELŐTT hívandó: a
     * LogSuccessfulLogin listener ebből tudja, hogyan lépett be a user.
     */
    public function loggingInWith(LoginMethod $method, ?string $provider = null): void
    {
        $this->pendingLogin = ['method' => $method, 'provider' => $provider];
    }

    /**
     * @return array{method: LoginMethod, provider: ?string}|null
     */
    public function pullPendingLogin(): ?array
    {
        return tap($this->pendingLogin, fn () => $this->pendingLogin = null);
    }

    public function userId(): ?int
    {
        $userId = auth()->id() ?? $this->origin()['user_id'] ?? null;

        return $userId === null ? null : (int) $userId;
    }

    public function ipAddress(): ?string
    {
        return $this->isHandlingRequest() ? request()->ip() : ($this->origin()['ip_address'] ?? null);
    }

    /**
     * @return array{impersonator_id: ?int, user_agent: ?string, trace_id: ?string, source: ?string}
     */
    public function metadata(): array
    {
        return [
            'impersonator_id' => $this->impersonatorId(),
            'user_agent' => $this->userAgent(),
            'trace_id' => Context::get(self::TRACE_ID_KEY),
            'source' => $this->source(),
        ];
    }

    /**
     * A Context::dehydrating() hívja minden queue-ba tett job payloadjának
     * összeállításakor (a $context egy másolat, a kérés saját Context-je nem
     * változik). Jobból indított jobnál nem írjuk felül: a másolat már
     * tartalmazza az eredeti kérés adatait.
     */
    public function addOriginTo(ContextRepository $context): void
    {
        if (! $this->isHandlingRequest()) {
            return;
        }

        $context->addHidden(self::ORIGIN_KEY, [
            'user_id' => $this->userId(),
            'impersonator_id' => $this->impersonatorId(),
            'ip_address' => $this->ipAddress(),
            'user_agent' => $this->userAgent(),
        ]);
    }

    private function isHandlingRequest(): bool
    {
        return $this->routeSource !== null;
    }

    private function source(): ?string
    {
        if ($this->jobs !== []) {
            return 'queue:'.end($this->jobs);
        }

        if ($this->routeSource !== null) {
            return $this->routeSource;
        }

        return $this->commands === [] ? null : 'console:'.end($this->commands);
    }

    private function impersonatorId(): ?int
    {
        if (! $this->isHandlingRequest()) {
            return $this->origin()['impersonator_id'] ?? null;
        }

        $request = request();
        $impersonatorId = $request->hasSession() ? $request->session()->get(self::IMPERSONATOR_SESSION_KEY) : null;

        return $impersonatorId === null ? null : (int) $impersonatorId;
    }

    private function userAgent(): ?string
    {
        if (! $this->isHandlingRequest()) {
            return $this->origin()['user_agent'] ?? null;
        }

        $userAgent = request()->userAgent();

        return $userAgent === null ? null : mb_substr($userAgent, 0, self::USER_AGENT_MAX_LENGTH);
    }

    /**
     * @return array{user_id?: ?int, impersonator_id?: ?int, ip_address?: ?string, user_agent?: ?string}
     */
    private function origin(): array
    {
        return Context::getHidden(self::ORIGIN_KEY) ?? [];
    }

    private function ensureTraceId(): void
    {
        if (! Context::has(self::TRACE_ID_KEY)) {
            Context::add(self::TRACE_ID_KEY, (string) Str::uuid());
        }
    }
}
