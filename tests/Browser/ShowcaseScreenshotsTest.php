<?php

namespace Tests\Browser;

use App\Enums\AlertChannelType;
use App\Enums\MonitorStatus;
use App\Enums\MonitorType;
use App\Enums\SubscriptionPlan;
use App\Models\AlertChannel;
use App\Models\Monitor;
use App\Models\MonitorAudit;
use App\Models\MonitorAuditIssue;
use App\Models\MonitorGroup;
use App\Models\MonitorIncident;
use App\Models\StatusPage;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A vendég nyitóoldal képernyőkép-carouseljéhez (resources/views/welcome.blade.php, "showcase") készít
 * képeket: egy Platinum csomagos, több ügyfelet kezelő ügynökségi fiók főbb oldalairól, asztali és mobil
 * nézetben, minden támogatott nyelven. NEM része a rendes Dusk-futásnak: csak a SHOWCASE_SCREENSHOTS=1
 * környezeti változóval fut, a kimenet a tests/Browser/screenshots/showcase-<nyelv>-<oldal>-<nézet>.png.
 * Utána a `python3 tests/Browser/showcase/optimize.py` állítja elő belőlük a public/images/showcase/ WebP
 * fájlokat. Futtatás: lásd docs (Fejlesztés / "Bemutató képernyőképek").
 */
class ShowcaseScreenshotsTest extends DuskTestCase
{
    /** Az oldalak: azonosító => útvonal-feloldó. A sorrend a carousel sorrendje is. */
    private const LOCALES = ['en', 'hu', 'de', 'fr', 'es'];

    public function test_it_captures_the_showcase_screenshots(): void
    {
        if (getenv('SHOWCASE_SCREENSHOTS') !== '1') {
            $this->markTestSkipped('Csak SHOWCASE_SCREENSHOTS=1 mellett fut (bemutató képernyőképek).');
        }

        $user = $this->createCompliantUser(['name' => 'Alex Morgan', 'email' => 'alex.morgan@northwind.dev']);
        Cache::memo()->put(SubscriptionPlan::planCacheKey($user->id), SubscriptionPlan::Platinum, 7200);

        [$detailMonitor, $statusPage] = $this->seedAgencyAccount($user);

        $pages = [
            'monitors' => ['/monitors', null],
            'monitor' => ['/monitors/'.$detailMonitor->id, null],
            // Ugyanaz a részletoldal, de az alsó részre (incidens-előzmények + weboldal-audit) görgetve.
            'monitor-audit' => ['/monitors/'.$detailMonitor->id, '#audit-title'],
            'alerts' => ['/alert-channels', null],
            'status-pages' => ['/status-pages', null],
            'status' => ['/status/'.$statusPage->slug, null],
        ];

        $locales = array_values(array_filter(explode(',', (string) getenv('SHOWCASE_LOCALES')))) ?: self::LOCALES;

        $this->browse(function (Browser $browser) use ($user, $pages, $locales) {
            $browser->loginAs($user)->visit('/monitors');
            $this->acceptCookies($browser);

            foreach ($locales as $locale) {
                // A nyelv-süti nincs titkosítva (lásd bootstrap/app.php), ezért encrypt = false.
                $browser->addCookie('app_locale', $locale, null, [], false);

                foreach ([['desktop', 1366, 860], ['mobile', 390, 844]] as [$view, $width, $height]) {
                    $browser->resize($width, $height);

                    foreach ($pages as $slug => [$path, $anchor]) {
                        $browser->visit($path)->waitFor('main, body')->pause(1800);
                        // Alapból az oldal tetejét mutatjuk; horgonynál a szakasz címéhez görgetünk (a fix fejléc ne takarja; a -110 px a szakaszkártya tetejét hagyja szabadon).
                        // A böngésző saját görgetősávjait elrejtjük, hogy ne kerüljenek a képre.
                        $scroll = $anchor === null
                            ? 'window.scrollTo(0, 0);'
                            : 'window.scrollTo(0, document.querySelector('.json_encode($anchor).').getBoundingClientRect().top + window.pageYOffset - 110);';
                        $browser->script("var w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); var n; while ((n = w.nextNode())) { n.nodeValue = n.nodeValue.replace('http://monitoring-nginx', 'https://status.example.com'); } {$scroll} var s = document.createElement('style'); s.textContent = '::-webkit-scrollbar{display:none} html{scrollbar-width:none}'; document.head.appendChild(s);");
                        $browser->screenshot("showcase-{$locale}-{$slug}-{$view}");
                    }
                }
            }
        });

        $this->assertTrue(true);
    }

    /**
     * Egy ügynökségi fiók: több ügyfél (csoport), 14 monitor 24 órás válaszidő-adattal és 90 napos
     * statisztikával, egy nyitott incidens, riasztási csatornák, publikus státuszoldal.
     *
     * @return array{0: Monitor, 1: StatusPage}
     */
    private function seedAgencyAccount(User $user): array
    {
        mt_srand(20261211);
        $now = Carbon::now();

        $groups = collect(['Acme Retail', 'Bluebird Studio', 'Cedar & Co', 'Delta Logistics'])
            ->mapWithKeys(fn (string $name) => [$name => tap(new MonitorGroup(['name' => $name]), function (MonitorGroup $g) use ($user) {
                $g->user_id = $user->id;
                $g->save();
            })]);

        // [név, URL, csoport, típus, állapot, átlagos válaszidő ms, health score]
        $definitions = [
            ['Acme Webshop', 'https://shop.acmeretail.com', 'Acme Retail', 'up', 240, 96],
            ['Acme Checkout API', 'https://api.acmeretail.com/health', 'Acme Retail', 'up', 120, 98],
            ['Acme Blog', 'https://blog.acmeretail.com', 'Acme Retail', 'up', 310, 91],
            ['Bluebird Portfolio', 'https://bluebird.studio', 'Bluebird Studio', 'up', 180, 94],
            ['Bluebird Client Portal', 'https://portal.bluebird.studio', 'Bluebird Studio', 'degraded', 820, 71],
            ['Cedar Booking', 'https://book.cedarandco.com', 'Cedar & Co', 'up', 260, 93],
            ['Cedar Landing', 'https://cedarandco.com', 'Cedar & Co', 'up', 150, 99],
            ['Cedar Newsletter', 'https://news.cedarandco.com', 'Cedar & Co', 'paused', 400, 88],
            ['Delta Tracking', 'https://track.deltalogistics.io', 'Delta Logistics', 'down', 310, 42],
            ['Delta Dashboard', 'https://app.deltalogistics.io', 'Delta Logistics', 'up', 340, 90],
            ['Delta Docs', 'https://docs.deltalogistics.io', 'Delta Logistics', 'up', 170, 97],
            ['Northwind Intranet', 'https://intranet.northwind.dev', null, 'up', 220, 95],
            ['Northwind API', 'https://api.northwind.dev', null, 'up', 110, 99],
            ['Northwind Status', 'https://status.northwind.dev', null, 'up', 90, 100],
        ];

        $monitors = collect();
        foreach ($definitions as [$name, $url, $group, $state, $avgMs, $score]) {
            $monitor = new Monitor([
                'name' => $name, 'type' => MonitorType::Http, 'url' => $url, 'method' => 'GET',
                'expected_status_min' => 200, 'expected_status_max' => 399,
                'check_interval_seconds' => 60, 'timeout_seconds' => 10,
                'is_paused' => $state === 'paused',
            ]);
            $monitor->user_id = $user->id;
            $monitor->monitor_group_id = $group ? $groups[$group]->id : null;
            $monitor->status = match ($state) {
                'down' => MonitorStatus::Down,
                'degraded' => MonitorStatus::Degraded,
                'paused' => MonitorStatus::Up,
                default => MonitorStatus::Up,
            };
            $monitor->consecutive_failures = $state === 'down' ? 5 : 0;
            $monitor->health_score = $score;
            $monitor->last_checked_at = $now->copy()->subSeconds(mt_rand(8, 50));
            $monitor->next_check_at = $now->copy()->addSeconds(mt_rand(10, 50));
            $monitor->ssl_expires_at = $now->copy()->addDays(mt_rand(25, 80));
            $monitor->domain_expires_at = $now->copy()->addDays(mt_rand(120, 400));
            $monitor->save();

            $this->seedHistory($monitor, $state, $avgMs, $now);
            $monitors->push($monitor);
        }

        // Nyitott incidens a "down" monitoron, néhány lezárt a többin.
        $down = $monitors->firstWhere('name', 'Delta Tracking');
        $this->createIncident($down, $now->copy()->subMinutes(17), null, 'connection_failed', 'timeout');
        $this->createIncident($monitors->firstWhere('name', 'Bluebird Client Portal'), $now->copy()->subDays(2)->subHours(3), $now->copy()->subDays(2)->subHours(2), 'http_status', 'unexpected_status: 503');
        $this->createIncident($monitors->firstWhere('name', 'Acme Webshop'), $now->copy()->subDays(9), $now->copy()->subDays(9)->addMinutes(12), 'timeout', 'timeout');
        $this->createIncident($monitors->firstWhere('name', 'Acme Webshop'), $now->copy()->subDays(21), $now->copy()->subDays(21)->addMinutes(4), 'http_status', 'unexpected_status: 502');
        $this->createIncident($monitors->firstWhere('name', 'Acme Webshop'), $now->copy()->subDays(40), $now->copy()->subDays(40)->addMinutes(31), 'connection_failed', 'connection_refused');

        // Riasztási csatornák.
        $channels = collect([
            ['Ops e-mail', AlertChannelType::Email, ['address' => 'ops@northwind.dev']],
            ['On-call phone (Telegram)', AlertChannelType::Telegram, ['chat_id' => '123456789', 'bot_token' => 'demo']],
            ['#alerts (Slack)', AlertChannelType::Slack, ['webhook_url' => 'https://hooks.slack.com/services/T000/B000/a1B2c3D4']],
            ['Client team (Discord)', AlertChannelType::Discord, ['webhook_url' => 'https://discord.com/api/webhooks/000/a1B2c3D4']],
            ['PagerDuty bridge (Webhook)', AlertChannelType::Webhook, ['url' => 'https://hooks.northwind.dev/pager']],
        ])->map(function (array $c) use ($user) {
            $channel = new AlertChannel(['name' => $c[0], 'type' => $c[1], 'config' => $c[2]]);
            $channel->user_id = $user->id;
            $channel->is_verified = true;
            $channel->save();

            return $channel;
        });
        foreach ($monitors as $i => $monitor) {
            $monitor->alertChannels()->attach($channels->slice(0, 2 + ($i % 3))->pluck('id'));
        }

        // Publikus státuszoldal az Acme ügyfélnek + egy belső.
        $pages = [
            ['acme-status', 'Acme Retail Status', ['Acme Webshop' => 'Online shop', 'Acme Checkout API' => 'Checkout', 'Acme Blog' => 'Blog']],
            ['delta-status', 'Delta Logistics Status', ['Delta Tracking' => 'Parcel tracking', 'Delta Dashboard' => 'Customer dashboard', 'Delta Docs' => 'API documentation']],
            ['northwind-internal', 'Northwind Internal Services', ['Northwind Intranet' => 'Intranet', 'Northwind API' => 'Public API']],
        ];
        $first = null;
        foreach ($pages as [$slug, $title, $items]) {
            $page = new StatusPage(['slug' => $slug, 'title' => $title, 'is_public' => true]);
            $page->user_id = $user->id;
            $page->save();
            $order = 0;
            foreach ($items as $monitorName => $display) {
                $page->monitors()->attach($monitors->firstWhere('name', $monitorName)->id, ['sort_order' => $order++, 'display_name' => $display]);
            }
            $first ??= $page;
        }

        $detail = $monitors->firstWhere('name', 'Acme Webshop');
        $this->seedAudit($detail, $now);

        return [$detail, $first];
    }

    /**
     * 24 órányi (10 percenkénti) ellenőrzés a listához/ábrákhoz, 90 napnyi napi statisztika a részletoldalhoz.
     */
    private function seedHistory(Monitor $monitor, string $state, int $avgMs, Carbon $now): void
    {
        $rows = [];
        for ($i = 0; $i < 144; $i++) {
            $at = $now->copy()->subMinutes($i * 10);
            $failed = ($state === 'down' && $i < 3) || ($state === 'degraded' && $i % 17 === 0);
            $wave = sin($i / 9) * 0.18 + (mt_rand(-12, 12) / 100);
            $rows[] = [
                'monitor_id' => $monitor->id,
                'checked_at' => $at,
                'is_up' => ! $failed,
                'status_code' => $failed ? null : 200,
                'response_time_ms' => $failed ? null : max(40, (int) round($avgMs * (1 + $wave))),
                'error' => $failed ? 'Connection timed out' : null,
                'region' => null,
            ];
        }
        DB::table('monitor_check_results')->insert($rows);

        $stats = [];
        for ($d = 0; $d < 90; $d++) {
            $bad = ($state === 'degraded' && $d % 9 === 0) || ($state === 'down' && $d < 1) || $d === 23;
            $stats[] = [
                'monitor_id' => $monitor->id,
                'date' => $now->copy()->subDays($d)->toDateString(),
                'checks' => 1440,
                'failures' => $bad ? mt_rand(4, 40) : 0,
                'uptime_percent' => $bad ? round(100 - mt_rand(30, 300) / 100, 2) : 100,
                'avg_response_ms' => (int) round($avgMs * (1 + mt_rand(-10, 10) / 100)),
                'p95_response_ms' => (int) round($avgMs * 1.7),
            ];
        }
        DB::table('monitor_daily_stats')->insert($stats);
    }

    private function createIncident(Monitor $monitor, Carbon $start, ?Carbon $end, string $cause, string $error): void
    {
        (new MonitorIncident)->forceFill([
            'monitor_id' => $monitor->id,
            'started_at' => $start,
            'resolved_at' => $end,
            'cause' => $cause,
            'last_error' => $error,
        ])->save();
    }

    private function seedAudit(Monitor $monitor, Carbon $now): void
    {
        $audit = (new MonitorAudit)->forceFill([
            'monitor_id' => $monitor->id,
            'ran_at' => $now->copy()->subHours(5),
            'score' => 92,
            'summary' => ['links_checked' => 128, 'broken_links' => 2, 'pages_checked' => 24],
        ]);
        $audit->save();

        foreach ([
            ['seo', 'warning', 'missing_meta_description', [], '/products/summer-sale'],
            ['seo', 'info', 'title_too_long', ['length' => 74], '/about'],
            ['technical', 'warning', 'missing_content_security_policy', [], null],
            ['links', 'warning', 'broken_link', ['status' => 404], '/blog/old-post'],
            ['accessibility', 'info', 'images_without_alt', ['count' => 6], '/gallery'],
        ] as [$category, $severity, $code, $params, $url]) {
            (new MonitorAuditIssue)->forceFill([
                'monitor_audit_id' => $audit->id,
                'category' => $category,
                'severity' => $severity,
                'code' => $code,
                'message_params' => $params,
                'url' => $url ? 'https://shop.acmeretail.com'.$url : null,
            ])->save();
        }
    }
}
