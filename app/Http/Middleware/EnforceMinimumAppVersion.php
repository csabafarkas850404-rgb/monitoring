<?php

namespace App\Http\Middleware;

use App\Support\MobileApp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A mobilapp minimum verziójának kikényszerítése az 'api' csoportban. Az app
 * minden kérésben küldi az X-App-Platform (ios|android) és az X-App-Version
 * (semver) fejlécet; ha a verzió kisebb a platform config/mobile.php-beli
 * minimumánál, 426 app_update_required a tárhely-URL-lel.
 *
 * A fejléc nélküli kérés átmegy (böngésző, booker-node belső hívás, egy még
 * fejlécet nem küldő build), és az értelmezhetetlen fejléc is: a minimum
 * verzió termékdöntés, nem biztonsági határ.
 *
 * A GET /api/v1/app/config route kivétel (withoutMiddleware): egy elavult
 * app is innen tudja meg a tárhely-URL-t és a legfrissebb verziót.
 */
class EnforceMinimumAppVersion
{
    public const string PLATFORM_HEADER = 'X-App-Platform';

    public const string VERSION_HEADER = 'X-App-Version';

    public function handle(Request $request, Closure $next): Response
    {
        $platform = strtolower(trim((string) $request->header(self::PLATFORM_HEADER)));
        $version = trim((string) $request->header(self::VERSION_HEADER));

        if (! MobileApp::isPlatform($platform) || ! MobileApp::isValidVersion($version)) {
            return $next($request);
        }

        $minimum = MobileApp::minimumVersion($platform);

        if ($minimum === null || ! MobileApp::isOlderThan($version, $minimum)) {
            return $next($request);
        }

        return response()->json([
            'message' => __('api-errors.app_update_required'),
            'error' => 'app_update_required',
            'minimum_version' => $minimum,
            'store_url' => MobileApp::storeUrl($platform),
        ], Response::HTTP_UPGRADE_REQUIRED);
    }
}
