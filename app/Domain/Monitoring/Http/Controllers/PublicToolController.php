<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Services\FreeAuditService;
use App\Http\Controllers\Controller;
use App\Rules\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Az ingyenes, regisztráció nélküli eszközök (weboldal-audit, SSL-, törött link- és biztonsági
 * fejléc-ellenőrző): lead magnet és SEO-belépő. Védelem: Turnstile, IP-alapú throttle (a route-on),
 * a cím SSRF-ellenőrzése, és domainenkénti, rövid ideig tartó eredmény-cache. A megvizsgált címet a
 * session őrzi, így a regisztráció után automatikusan monitor lesz belőle.
 */
class PublicToolController extends Controller
{
    public const string SESSION_KEY = 'free_audit_url';

    private const int CACHE_SECONDS = 3600;

    public function show(string $tool): View
    {
        abort_unless(in_array($tool, FreeAuditService::TOOLS, true), 404);

        return view('monitoring.tools.show', ['tool' => $tool, 'result' => null, 'url' => old('url', '')]);
    }

    public function run(Request $request, string $tool, FreeAuditService $service): View
    {
        abort_unless(in_array($tool, FreeAuditService::TOOLS, true), 404);

        $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'cf-turnstile-response' => [new Turnstile],
        ]);

        try {
            $url = $service->normalize((string) $request->input('url'));
        } catch (UnsafeTargetException $exception) {
            throw ValidationException::withMessages(['url' => $this->messageFor($exception)]);
        }

        $result = Cache::remember(FreeAuditService::cacheKey($tool, $url), self::CACHE_SECONDS, fn (): array => $service->run($tool, $url));

        $request->session()->put(self::SESSION_KEY, $url);

        return view('monitoring.tools.show', ['tool' => $tool, 'result' => $result, 'url' => $url]);
    }

    private function messageFor(UnsafeTargetException $exception): string
    {
        return match ($exception->reason) {
            UnsafeTargetException::SCHEME_NOT_ALLOWED => __('monitoring.validation.public_url.scheme'),
            UnsafeTargetException::PORT_NOT_ALLOWED => __('monitoring.validation.public_url.port'),
            UnsafeTargetException::PRIVATE_ADDRESS => __('monitoring.validation.public_url.private'),
            UnsafeTargetException::UNRESOLVABLE => __('monitoring.tools.unresolvable'),
            default => __('monitoring.validation.public_url.invalid'),
        };
    }
}
