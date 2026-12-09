<?php

namespace App\Domain\Monitoring\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Egy publikus belépő kérésből meghatározza az első érintést: forrás, médium, kampány (utm_* paraméterekből),
 * ennek hiányában a külső Referer gazdagépe. Csak a gazdagépet és az útvonalat tartja meg, lekérdezés-
 * paramétert és személyes adatot nem.
 */
class AttributionResolver
{
    public const string SESSION_KEY = 'marketing_attribution';

    public const string DIRECT = 'direct';

    public const string REFERRAL_PROGRAM = 'referral-program';

    /**
     * @return array{source: string, medium: ?string, campaign: ?string, referrer_host: ?string, landing_path: string}
     */
    public function fromRequest(Request $request): array
    {
        $source = $this->clean($request->query('utm_source'));
        $medium = $this->clean($request->query('utm_medium'));
        $campaign = $this->clean($request->query('utm_campaign'));
        $host = $this->externalReferrerHost($request);

        if ($source === null && $request->routeIs('referrals.capture')) {
            $source = self::REFERRAL_PROGRAM;
            $medium ??= 'invite';
        }

        if ($source === null && $host !== null) {
            $source = $host;
            $medium ??= 'referral';
        }

        return [
            'source' => $source ?? self::DIRECT,
            'medium' => $medium,
            'campaign' => $campaign,
            'referrer_host' => $host,
            'landing_path' => Str::limit('/'.ltrim($request->path(), '/'), 190, ''),
        ];
    }

    /**
     * Kisbetűs, csak [a-z0-9._-] karakterek, legfeljebb 64 hosszan; üres vagy nem szöveges érték null.
     */
    public function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = Str::limit(preg_replace('/[^a-z0-9._-]+/', '-', Str::lower(trim($value))) ?? '', 64, '');
        $clean = trim($clean, '-');

        return $clean === '' ? null : $clean;
    }

    private function externalReferrerHost(Request $request): ?string
    {
        $referer = $request->headers->get('referer');
        $host = is_string($referer) ? parse_url($referer, PHP_URL_HOST) : null;

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = Str::lower(preg_replace('/^www\./', '', $host) ?? $host);
        $own = Str::lower(preg_replace('/^www\./', '', $request->getHost()) ?? $request->getHost());

        return $host === $own ? null : Str::limit($host, 190, '');
    }
}
