<?php

namespace App\Domain\Monitoring\Http\Middleware;

use App\Domain\Monitoring\Support\AttributionResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A publikus belépő oldalakon (nyitóoldal, ingyenes eszközök, meghívó link, partneroldal) a sessionbe teszi
 * az első érintést, hogy regisztrációkor a RecordSignupAttribution listener elmenthesse. Az első érintés
 * marad, kivéve ha az eddigi csak "direct" volt (vagy csak külső Referer), az új pedig kifejezett utm_source-t hoz.
 * Bejelentkezett felhasználónál nem fut (nincs mit rögzíteni); csak GET-kérésre.
 */
class CaptureAttribution
{
    public function __construct(private readonly AttributionResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->user() === null && $request->hasSession()) {
            $current = $request->session()->get(AttributionResolver::SESSION_KEY);
            $incoming = $this->resolver->fromRequest($request);

            if (! is_array($current) || $this->isStronger($incoming, $current, $request)) {
                $request->session()->put(AttributionResolver::SESSION_KEY, $incoming);
            }
        }

        return $next($request);
    }

    /**
     * @param  array<string, mixed>  $incoming
     * @param  array<string, mixed>  $current
     */
    private function isStronger(array $incoming, array $current, Request $request): bool
    {
        $explicit = $this->resolver->clean($request->query('utm_source')) !== null;

        return $explicit && ($current['medium'] ?? null) !== 'invite' && ($current['source'] === AttributionResolver::DIRECT || ($current['medium'] ?? null) === 'referral');
    }
}
