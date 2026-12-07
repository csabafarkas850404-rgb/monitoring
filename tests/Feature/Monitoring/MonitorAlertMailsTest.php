<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorIncident;
use App\Domain\Monitoring\Notifications\AlertChannelTestNotification;
use App\Domain\Monitoring\Notifications\AlertChannelVerificationNotification;
use App\Domain\Monitoring\Notifications\DomainExpiringSoonNotification;
use App\Domain\Monitoring\Notifications\MonitorAlertNotification;
use App\Domain\Monitoring\Notifications\MonitorDownNotification;
use App\Domain\Monitoring\Notifications\MonitorRecoveredNotification;
use App\Domain\Monitoring\Notifications\SslExpiringSoonNotification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MonitorAlertMailsTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function locales(): array
    {
        return array_combine(['hu', 'en', 'de', 'fr', 'es', 'ar'], array_map(fn (string $locale): array => [$locale], ['hu', 'en', 'de', 'fr', 'es', 'ar']));
    }

    /**
     * @return list<MonitorAlertNotification>
     */
    private function notifications(): array
    {
        $monitor = Monitor::factory()->unowned()->make([
            'name' => 'Webshop',
            'url' => 'https://shop.example.com/',
            'ssl_expires_at' => CarbonImmutable::parse('2027-01-15 12:00:00'),
            'domain_expires_at' => CarbonImmutable::parse('2027-02-01 12:00:00'),
        ]);
        $down = MonitorIncident::factory()->make(['monitor_id' => 0, 'started_at' => CarbonImmutable::parse('2026-12-07 10:00:00'), 'last_error' => 'unexpected_status: 503']);
        $recovered = MonitorIncident::factory()->make(['monitor_id' => 0, 'started_at' => CarbonImmutable::parse('2026-12-07 10:00:00'), 'resolved_at' => CarbonImmutable::parse('2026-12-07 10:42:00')]);

        return [
            new MonitorDownNotification($monitor, $down),
            new MonitorRecoveredNotification($monitor, $recovered),
            new SslExpiringSoonNotification($monitor, 14),
            new DomainExpiringSoonNotification($monitor, 7),
        ];
    }

    #[DataProvider('locales')]
    public function test_every_alert_renders_fully_translated_in_every_language(string $locale): void
    {
        app()->setLocale($locale);
        $user = new User(['name' => 'Anna']);

        foreach ($this->notifications() as $notification) {
            $mail = $notification->toMail($user);
            $html = (string) $mail->render();

            $this->assertStringContainsString('Webshop', $mail->subject, "{$locale}: subject of ".$notification::class);
            $this->assertStringContainsString('shop.example.com', $html);
            $this->assertStringNotContainsString('monitoring.alerts', $html, "{$locale}: untranslated key in ".$notification::class);
            $this->assertStringNotContainsString('monitoring.errors', $html);
            $this->assertStringNotContainsString(':monitor', $html, "{$locale}: unreplaced placeholder");
            $this->assertStringNotContainsString(':days', $html);
            $this->assertStringNotContainsString(':cause', $html);
        }
    }

    public function test_the_down_mail_explains_the_cause_and_the_start_time(): void
    {
        app()->setLocale('en');
        [$down] = $this->notifications();

        $html = (string) $down->toMail(new User(['name' => 'Anna']))->render();

        $this->assertStringContainsString('Unexpected HTTP status code: 503.', $html);
        $this->assertStringContainsString('2026-12-07', $html);
    }

    public function test_the_expiry_mails_name_the_remaining_days_and_the_date(): void
    {
        app()->setLocale('en');
        [, , $ssl, $domain] = $this->notifications();

        $this->assertStringContainsString('expires in 14 days (2027-01-15)', (string) $ssl->toMail(new User(['name' => 'Anna']))->render());
        $this->assertStringContainsString('expires in 7 days (2027-02-01)', (string) $domain->toMail(new User(['name' => 'Anna']))->render());
    }

    public function test_the_bell_message_uses_the_recipients_language(): void
    {
        [$down] = $this->notifications();

        $this->assertSame('Webshop nem elérhető', $down->bellMessage('hu')['title']);
        $this->assertSame('Webshop is down', $down->bellMessage('en')['title']);
        $this->assertSame('Webshop (https://shop.example.com/) is not reachable.', $down->bellMessage('en')['body']);
    }

    public function test_alerts_go_out_on_the_mail_queue(): void
    {
        [$down] = $this->notifications();

        $this->assertSame(['mail' => 'mail'], $down->viaQueues());
        $this->assertSame(['mail'], $down->via(new User));
    }

    #[DataProvider('locales')]
    public function test_the_channel_mails_render_fully_translated_in_every_language(string $locale): void
    {
        $channel = AlertChannel::factory()->unowned()->make(['name' => 'Ops team']);

        foreach ([new AlertChannelVerificationNotification($channel, 'https://monitoring.test/alert-channels/1/verify?signature=x'), new AlertChannelTestNotification($channel)] as $notification) {
            app()->setLocale($locale);
            $mail = $notification->toMail(new AnonymousNotifiable);
            $html = (string) $mail->render();

            $this->assertNotSame('', $mail->subject);
            $this->assertStringNotContainsString('monitoring.channels', $html, "{$locale}: untranslated key in ".$notification::class);
            $this->assertStringNotContainsString('monitoring.alerts', $html);
        }
    }
}
