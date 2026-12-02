<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * A /.well-known/* fájlok, amikkel a natív appok az iOS Universal Links /
 * Android App Links hozzárendelést igazolják (lásd config/mobile.php
 * 'deep_links'). Publikus, session/cookie és webes kapuk nélküli, átirányítás
 * nélküli JSON-válaszok: az operációs rendszer (és az Apple CDN-je) hívja,
 * nem böngésző. Ha a platform adatai nincsenek beállítva, 404 (üres törzs:
 * a hibaoldal nézete session nélkül nem renderelhető).
 */
class WellKnownController extends Controller
{
    /**
     * iOS: apple-app-site-association (kiterjesztés nélkül, application/json).
     */
    public function appleAppSiteAssociation(): JsonResponse|Response
    {
        $teamId = (string) config('mobile.deep_links.ios.team_id');
        $bundleId = (string) config('mobile.deep_links.ios.bundle_id');

        if ($teamId === '' || $bundleId === '') {
            return $this->notConfigured();
        }

        return $this->json([
            'applinks' => [
                'details' => [[
                    'appIDs' => ["{$teamId}.{$bundleId}"],
                    'components' => array_map(
                        fn (string $path): array => ['/' => $path],
                        config('mobile.deep_links.paths'),
                    ),
                ]],
            ],
        ]);
    }

    /**
     * Android: assetlinks.json (Digital Asset Links).
     */
    public function assetLinks(): JsonResponse|Response
    {
        $package = (string) config('mobile.deep_links.android.package_name');
        $fingerprints = config('mobile.deep_links.android.sha256_cert_fingerprints');

        if ($package === '' || $fingerprints === []) {
            return $this->notConfigured();
        }

        return $this->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => $package,
                'sha256_cert_fingerprints' => $fingerprints,
            ],
        ]]);
    }

    /**
     * @param  array<int|string, mixed>  $data
     */
    private function json(array $data): JsonResponse
    {
        return response()->json($data, 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }

    private function notConfigured(): Response
    {
        return response()->noContent(404);
    }
}
