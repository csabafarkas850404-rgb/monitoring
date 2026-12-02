<?php

namespace App\Http\Resources;

use App\Support\LocaleManager;
use App\Support\LoginMethods;
use App\Support\MobileApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A GET /api/v1/app/config válasza. Nincs mögötte modell: a tartalom a
 * konfigurációból épül (config/mobile.php, config/login.php, a
 * nyelvválasztó csomag konfigja), ezért nem kérdez le DB-t.
 *
 * - platforms.{ios,android}: minimum_version, latest_version, store_url (null,
 *   ha nincs beállítva);
 * - login_methods: az engedélyezett belépési módok (password, email_link, sms,
 *   google, facebook, apple); a közösségi módok a mobilappra érvényes feltétellel
 *   (natív kliens-azonosítók, lásd LoginMethods::isEnabledForApp());
 * - locales / default_locale: a támogatott nyelvek;
 * - urls: az ÁSZF, az adatkezelési tájékoztató, a support, a fellebbezés (a felfüggesztett
 *   user nem kap tokent, ezért a webre kell küldeni) és az impresszum weboldal URL-je.
 *
 * Árat, vásárlási vagy előfizetés-kezelő linket NEM tartalmaz: az appban nincs fizetés, és a
 * vásárlásra mutató külső link az App Store / Google Play jóváhagyását veszélyeztetné.
 */
class AppConfigResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locales = app(LocaleManager::class);

        return [
            'platforms' => collect(MobileApp::PLATFORMS)->mapWithKeys(fn (string $platform): array => [
                $platform => [
                    'minimum_version' => MobileApp::minimumVersion($platform),
                    'latest_version' => MobileApp::latestVersion($platform),
                    'store_url' => MobileApp::storeUrl($platform),
                ],
            ])->all(),
            'login_methods' => $this->loginMethods(),
            'locales' => array_keys($locales->supportedLocales()),
            'default_locale' => $locales->defaultLocale(),
            'urls' => [
                'terms' => route('legal-compliance::documents.list', ['type' => 'terms']),
                'privacy_policy' => route('legal-compliance::documents.list', ['type' => 'privacy_policy']),
                'support' => route('support.report.index'),
                'appeal' => route('appeal.show'),
                'impressum' => route('impressum.index'),
            ],
        ];
    }

    /**
     * Az e-mail + jelszó mindig elérhető, a többi a config/login.php
     * kapcsolóitól (és a social providerek client_id-jától) függ - lásd
     * App\Support\LoginMethods.
     *
     * @return list<string>
     */
    private function loginMethods(): array
    {
        return array_values(array_filter(
            ['password', 'email_link', 'sms', 'google', 'facebook', 'apple'],
            fn (string $method): bool => $method === 'password' || LoginMethods::isEnabledForApp($method),
        ));
    }

    /**
     * A konfiguráció ritkán változik, de minden app-indításnál lekérik: a
     * publikus cache (és a CDN) tehermentesíti a kiszolgálót.
     */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setPublic()->setMaxAge(60);
    }
}
