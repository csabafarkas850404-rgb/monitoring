<?php

namespace App\Services;

use App\Models\DynamoFcmToken;
use App\Models\User;
use App\Support\DynamoBatchDelete;
use Google\Auth\Cache\FileSystemCacheItemPool;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Http\HttpClientOptions;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\ApnsConfig;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FirebaseNotification;
use Kreait\Firebase\Messaging\WebPushConfig;
use Throwable;

/**
 * Push (FCM) küldés az értesítésekhez - lásd App\Services\UserNotificationService.
 *
 * A tokenek platformja (DynamoFcmToken::$platform: web, ios, android)
 * szerint külön-külön csomagolt üzenet megy (egy multicast platformonként):
 * web - WebPushConfig és a data-ban az 'url' (a böngésző erre navigál);
 * android - AndroidConfig (notification channel a configból); ios -
 * ApnsConfig (apns-priority 10, alapértelmezett hang, thread-id, badge az
 * olvasatlan értesítések számával). A data app-semleges: az értesítés
 * típusa és notification_id-ja; url nélkül.
 */
class PushNotificationService
{
    /**
     * A $messaging és az $unreadCounts opcionálisan injektálható (pl.
     * tesztből, fake/mock implementációval) - ha nincs megadva, lazy módon a
     * valódi Firebase klienst építi fel a service-account configból, illetve
     * a konténerből oldja fel a számlálókat.
     */
    public function __construct(
        private ?Messaging $messaging = null,
        private ?UnreadCountsService $unreadCounts = null,
    ) {}

    public function isConfigured(): bool
    {
        return filled(config('services.firebase.credentials'));
    }

    /**
     * Push küldése tetszőleges (admin által küldött, vagy rendszer-
     * esemény) értesítéshez - lásd App\Services\
     * UserNotificationService. A cím/szöveg/típus paraméterezhető. Az $url csak
     * a webes tokenekhez kerül a data-ba; a natív appok a típusból és a
     * $notificationId-ból (a DynamoUserNotification sort_key-e) navigálnak.
     *
     * @param  list<string>  $platforms  csak ezekre az FCM-platformokra megy a push; üres = mind
     */
    public function sendGenericNotification(User $recipient, string $title, string $body, string $type, ?string $url = null, ?string $notificationId = null, array $platforms = []): void
    {
        $this->sendToUserTokens(
            $recipient->id,
            FirebaseNotification::create($title, $body),
            array_filter([
                'type' => $type,
                'notification_id' => $notificationId,
            ]),
            webUrl: $url,
            androidChannel: 'default',
            threadId: $type,
            platforms: $platforms,
        );
    }

    /**
     * A recipient tokenjeinek platformonkénti csoportjaira külön multicast
     * megy, a platformnak megfelelő csomagolással. Az időközben érvénytelenné
     * vált (törölt/visszavont) tokeneket automatikusan törli.
     *
     * @param  array<string, string>  $data  app-semleges, csupa string érték
     * @param  ?string  $webUrl  csak a webes tokenek data-jába kerül
     * @param  string  $androidChannel  a services.firebase.android_channels kulcsa
     * @param  ?string  $threadId  iOS thread-id, ha nincs beszélgetés-azonosító
     * @param  list<string>  $platforms  csak ezekre a platformokra megy a push; üres = mind
     */
    private function sendToUserTokens(
        int $userId,
        FirebaseNotification $notification,
        array $data,
        ?string $webUrl = null,
        string $androidChannel = 'default',
        ?string $threadId = null,
        array $platforms = [],
    ): void {
        if (! $this->isConfigured()) {
            return;
        }

        $tokensByPlatform = DynamoFcmToken::where('user_id', $userId)
            ->withIndex('user_id-index')
            ->get()
            ->filter(fn (DynamoFcmToken $fcmToken) => $platforms === [] || in_array($this->platformOf($fcmToken), $platforms, true))
            ->groupBy(fn (DynamoFcmToken $fcmToken) => $this->platformOf($fcmToken));

        if ($tokensByPlatform->isEmpty()) {
            return;
        }

        $staleTokens = [];

        foreach ($tokensByPlatform as $platform => $platformTokens) {
            $message = CloudMessage::new()
                ->withNotification($notification)
                ->withData($platform === DynamoFcmToken::PLATFORM_WEB ? array_filter([...$data, 'url' => $webUrl]) : $data);

            $message = match ($platform) {
                DynamoFcmToken::PLATFORM_ANDROID => $message->withAndroidConfig($this->androidConfig($androidChannel)),
                DynamoFcmToken::PLATFORM_IOS => $message->withApnsConfig($this->apnsConfig($userId, $threadId)),
                default => $message->withWebPushConfig(WebPushConfig::new()->withHighUrgency()),
            };

            try {
                $report = $this->messaging()->sendMulticast($message, $platformTokens->pluck('token')->all());
            } catch (Throwable $e) {
                // Egy platform hibája nem akadályozza a többi platform küldését.
                report($e);

                continue;
            }

            $staleTokens = [...$staleTokens, ...$report->invalidTokens(), ...$report->unknownTokens()];
        }

        // Kulcs (token) szerinti csoportos törlés, előzetes beolvasás nélkül -
        // egy érvénytelen token gazdájától függetlenül törlendő.
        DynamoBatchDelete::keys(new DynamoFcmToken, array_map(fn (string $token) => ['token' => $token], $staleTokens));
    }

    /**
     * A platform nélküli (régi) tokenek és az ismeretlen értékek webesnek
     * számítanak.
     */
    private function platformOf(DynamoFcmToken $fcmToken): string
    {
        return in_array($fcmToken->platform, DynamoFcmToken::MOBILE_PLATFORMS, true)
            ? $fcmToken->platform
            : DynamoFcmToken::PLATFORM_WEB;
    }

    /**
     * Normál prioritású Android-üzenet, a notification channel a configból.
     */
    private function androidConfig(string $channel): AndroidConfig
    {
        return AndroidConfig::fromArray([
            'priority' => 'normal',
            'notification' => array_filter([
                'channel_id' => config("services.firebase.android_channels.{$channel}"),
            ]),
        ]);
    }

    /**
     * apns-priority 10 (azonnali), alapértelmezett hang; a thread-id csoportosítja
     * az értesítéseket. A badge az olvasatlan értesítések száma.
     */
    private function apnsConfig(int $userId, ?string $threadId): ApnsConfig
    {
        $config = ApnsConfig::new()->withImmediatePriority()->withDefaultSound();

        if ($threadId !== null) {
            $config = $config->withApsField('thread-id', $threadId);
        }

        $badge = $this->badgeCount($userId);

        return $badge === null ? $config : $config->withBadge($badge);
    }

    /**
     * Az iOS-ikon badge-e: az olvasatlan értesítések száma. Olcsó: az
     * értesítés-számláló hiányában egyetlen DynamoDB Query számolja újra (és
     * cache-eli), amit a user app-megnyitáskor úgyis lekérne. Csak iOS
     * tokennel rendelkező címzettnél fut, a háttérben (external queue). Ha
     * bármi elbukik, badge nélkül megy a push; a services.firebase.ios_badge
     * kapcsolóval kikapcsolható.
     */
    private function badgeCount(int $userId): ?int
    {
        if (! config('services.firebase.ios_badge')) {
            return null;
        }

        try {
            $counts = ($this->unreadCounts ??= app(UnreadCountsService::class))->forUser($userId);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $counts['notifications'];
    }

    /**
     * Az OAuth access tokent (1 óráig érvényes) fájl-alapú PSR-6 cache-ben
     * tartjuk: a Kreait alapból csak memóriában, a Factory példányán belül
     * cache-eli, ami PHP-FPM alatt kérésenként (és job-onként) elveszett -
     * minden push előtt egy plusz Google OAuth-hívás futott. A google/auth
     * FileSystemCacheItemPool-ja már a függőségek között van (a Kreait
     * hozza), így nem kell új csomag; taszkonként óránként egy tokenkérés
     * marad. A timeoutok nélkül egy lógó FCM-hívás a hívó workert a PHP-FPM
     * request_terminate_timeout-jáig (65 mp) kötötte volna le.
     */
    private function messaging(): Messaging
    {
        return $this->messaging ??= (new Factory)
            ->withServiceAccount(config('services.firebase.credentials'))
            ->withAuthTokenCache(new FileSystemCacheItemPool(storage_path('framework/cache/firebase-auth')))
            ->withHttpClientOptions(HttpClientOptions::default()
                ->withConnectTimeout((float) config('services.firebase.connect_timeout'))
                ->withTimeout((float) config('services.firebase.timeout')))
            ->createMessaging();
    }
}
