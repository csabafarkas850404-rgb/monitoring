<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Enums\PhoneCodePurpose;
use App\Enums\PhoneCodeSendStatus;
use App\Jobs\RecordHybridAuditLogJob;
use App\Services\PhoneCodeService;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Session\Session;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Tests\TestCase;

class PhoneCodeServiceTest extends TestCase
{
    private const string PHONE = '+36301234567';

    private ?string $lastSentCode = null;

    private Session $session;

    protected function setUp(): void
    {
        parent::setUp();

        // A globális SMS-megszakító riasztását (report()) a handler a hibanaplóba
        // (reported_errors, logged_events) írná; ez a teszt nem fut adatbázis-
        // tranzakcióban, így MySQL-en (CI) a sorok a többi teszt elé maradnának.
        Exceptions::fake();

        config([
            'login.sms.ttl_minutes' => 10,
            'login.sms.max_attempts' => 5,
        ]);

        $this->session = $this->newSession();

        $this->app->instance(SmsSender::class, new class($this->lastSentCode) implements SmsSender
        {
            public function __construct(private ?string &$lastSentCode) {}

            public function send(string $phoneNumber, string $message): void
            {
                preg_match('/\d{6}/', $message, $matches);
                $this->lastSentCode = $matches[0];
            }
        });
    }

    public function test_the_correct_code_is_rejected_after_the_maximum_number_of_attempts(): void
    {
        $service = app(PhoneCodeService::class);
        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $service->verifyCode(self::PHONE, $this->wrongCode(), $this->session, PhoneCodePurpose::Login);
        }

        $this->assertFalse($service->verifyCode(self::PHONE, $this->lastSentCode, $this->session, PhoneCodePurpose::Login));
    }

    public function test_the_correct_code_is_accepted_after_fewer_wrong_attempts_than_the_maximum(): void
    {
        $service = app(PhoneCodeService::class);
        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $service->verifyCode(self::PHONE, $this->wrongCode(), $this->session, PhoneCodePurpose::Login);
        }

        $this->assertTrue($service->verifyCode(self::PHONE, $this->lastSentCode, $this->session, PhoneCodePurpose::Login));
    }

    public function test_a_wrong_attempt_does_not_extend_the_lifetime_of_the_code(): void
    {
        $this->freezeTime();
        $service = app(PhoneCodeService::class);
        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);
        $this->travel(9)->minutes();
        $service->verifyCode(self::PHONE, $this->wrongCode(), $this->session, PhoneCodePurpose::Login);
        $this->travel(2)->minutes();

        $isVerified = $service->verifyCode(self::PHONE, $this->lastSentCode, $this->session, PhoneCodePurpose::Login);

        $this->assertFalse($isVerified);
    }

    public function test_sending_a_code_wrong_attempts_and_running_out_of_attempts_are_audited_without_the_number(): void
    {
        $service = app(PhoneCodeService::class);
        Bus::fake([RecordHybridAuditLogJob::class]);
        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $service->verifyCode(self::PHONE, $this->wrongCode(), $this->session, PhoneCodePurpose::Login);
        }

        $auditableId = PhoneCodeService::AUDIT_ID_PREFIX.PhoneNumber::hash(self::PHONE);
        foreach (['phone_code_sent' => 1, 'phone_code_failed' => 5, 'phone_code_attempts_exhausted' => 1] as $event => $times) {
            $this->assertCount($times, Bus::dispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === $event
                && $job->auditableType === 'AuthEvent'
                && $job->auditableId === $auditableId
                && ! str_contains(json_encode($job->newValues), '1234567')), $event);
        }
    }

    public function test_hitting_the_daily_sms_limit_is_audited(): void
    {
        config(['login.sms.daily_limit_per_phone_and_ip' => 1, 'login.sms.resend_seconds' => 0]);
        $service = app(PhoneCodeService::class);
        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);
        Bus::fake([RecordHybridAuditLogJob::class]);

        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'phone_code_daily_limit'
            && $job->newValues['limit'] === 'phone_and_ip');
    }

    public function test_the_global_hourly_sms_limit_blocks_sending_for_any_number_and_is_audited(): void
    {
        config(['login.sms.global_hourly_limit' => 2, 'login.sms.resend_seconds' => 0]);
        $service = app(PhoneCodeService::class);

        $this->assertSame(PhoneCodeSendStatus::Sent, $service->sendCode('+36301111111', $this->session, PhoneCodePurpose::Login));
        $this->assertSame(PhoneCodeSendStatus::Sent, $service->sendCode('+36302222222', $this->session, PhoneCodePurpose::Login));
        $sentCode = $this->lastSentCode;
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->assertSame(PhoneCodeSendStatus::GloballyUnavailable, $service->sendCode('+36303333333', $this->session, PhoneCodePurpose::Login));

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'phone_code_global_limit'
            && $job->newValues['limit'] === 'hourly');
        $this->assertSame($sentCode, $this->lastSentCode, 'A blokkolt kérésre nem mehet SMS.');
    }

    public function test_the_global_daily_sms_limit_blocks_sending_even_when_the_hourly_limit_is_disabled(): void
    {
        config(['login.sms.global_hourly_limit' => 0, 'login.sms.global_daily_limit' => 1, 'login.sms.resend_seconds' => 0]);
        $service = app(PhoneCodeService::class);

        $this->assertSame(PhoneCodeSendStatus::Sent, $service->sendCode('+36301111111', $this->session, PhoneCodePurpose::Login));
        $this->assertSame(PhoneCodeSendStatus::GloballyUnavailable, $service->sendCode('+36302222222', $this->session, PhoneCodePurpose::Login));
    }

    public function test_both_global_sms_limits_set_to_zero_disable_the_circuit_breaker(): void
    {
        config(['login.sms.global_hourly_limit' => 0, 'login.sms.global_daily_limit' => 0, 'login.sms.resend_seconds' => 0]);
        $service = app(PhoneCodeService::class);

        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(PhoneCodeSendStatus::Sent, $service->sendCode('+3630111111'.$i, $this->session, PhoneCodePurpose::Login));
        }
    }

    public function test_the_global_sms_limit_is_reported_once_per_hour_and_window(): void
    {
        Exceptions::fake();
        config(['login.sms.global_hourly_limit' => 1, 'login.sms.resend_seconds' => 0]);
        $service = app(PhoneCodeService::class);
        $service->sendCode('+36301111111', $this->session, PhoneCodePurpose::Login);

        $service->sendCode('+36302222222', $this->session, PhoneCodePurpose::Login);
        $service->sendCode('+36303333333', $this->session, PhoneCodePurpose::Login);

        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'globális SMS-megszakító'));
    }

    public function test_the_log_driver_is_refused_in_production_without_sending_or_consuming_quota(): void
    {
        $this->app['env'] = 'production';
        config(['login.sms.driver' => 'log', 'login.sms.resend_seconds' => 0]);
        $service = app(PhoneCodeService::class);

        $this->assertSame(PhoneCodeSendStatus::GloballyUnavailable, $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login));
        $this->assertSame(PhoneCodeSendStatus::GloballyUnavailable, $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login));

        $this->assertNull($this->lastSentCode);
        // Óránként egyszer jelez a hibajelentőn át, és nem fogyaszt a számonkénti keretből.
        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'SMS_DRIVER'));
        $this->assertSame(0, RateLimiter::attempts('phone_code_daily:'.PhoneNumber::hash(self::PHONE)));
    }

    public function test_the_sns_driver_sends_normally_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['login.sms.driver' => 'sns']);

        $status = app(PhoneCodeService::class)->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);

        $this->assertSame(PhoneCodeSendStatus::Sent, $status);
        $this->assertNotNull($this->lastSentCode);
    }

    public function test_the_log_driver_still_sends_outside_production(): void
    {
        config(['login.sms.driver' => 'log']);

        $status = app(PhoneCodeService::class)->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);

        $this->assertSame(PhoneCodeSendStatus::Sent, $status);
        Exceptions::assertNothingReported();
    }

    public function test_rejected_sends_do_not_use_up_the_global_daily_limit(): void
    {
        config(['login.sms.global_hourly_limit' => 1, 'login.sms.global_daily_limit' => 2, 'login.sms.resend_seconds' => 0]);
        $service = app(PhoneCodeService::class);
        $this->assertSame(PhoneCodeSendStatus::Sent, $service->sendCode('+36301111111', $this->session, PhoneCodePurpose::Login));

        // Az órás keret elfogyott: a további kísérletek elutasítva, de a napi keretből nem fogynak.
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(PhoneCodeSendStatus::GloballyUnavailable, $service->sendCode('+3630222222'.$i, $this->session, PhoneCodePurpose::Login));
        }

        // A következő órában a napi keret második SMS-e még kimegy.
        $this->travel(1)->hours();
        $this->assertSame(PhoneCodeSendStatus::Sent, $service->sendCode('+36303333333', $this->session, PhoneCodePurpose::Login));
        $this->assertSame(PhoneCodeSendStatus::GloballyUnavailable, $service->sendCode('+36304444444', $this->session, PhoneCodePurpose::Login));
    }

    public function test_a_globally_blocked_send_does_not_consume_the_per_phone_daily_quota(): void
    {
        config(['login.sms.global_hourly_limit' => 1, 'login.sms.daily_limit_per_phone' => 1, 'login.sms.resend_seconds' => 0]);
        $service = app(PhoneCodeService::class);
        $service->sendCode('+36301111111', $this->session, PhoneCodePurpose::Login);

        $this->assertSame(PhoneCodeSendStatus::GloballyUnavailable, $service->sendCode('+36302222222', $this->session, PhoneCodePurpose::Login));

        config(['login.sms.global_hourly_limit' => 100]);
        $this->assertSame(PhoneCodeSendStatus::Sent, $service->sendCode('+36302222222', $this->session, PhoneCodePurpose::Login));
    }

    public function test_a_code_requested_in_another_session_does_not_replace_the_owners_code(): void
    {
        $service = app(PhoneCodeService::class);
        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);
        $ownersCode = $this->lastSentCode;

        $this->assertSame(PhoneCodeSendStatus::Sent, $service->sendCode(self::PHONE, $this->newSession(), PhoneCodePurpose::Login));

        $this->assertTrue($service->verifyCode(self::PHONE, $ownersCode, $this->session, PhoneCodePurpose::Login));
    }

    /**
     * A mobil API-n a session szerepét a challenge_id veszi át: a kód csak az ugyanazzal a
     * challenge_id-vel ellenőrizhető, és a kötések egymástól függetlenek.
     */
    public function test_a_code_sent_for_a_challenge_id_is_verified_only_with_that_challenge_id(): void
    {
        $service = app(PhoneCodeService::class);
        $service->sendCode(self::PHONE, 'challenge-a', PhoneCodePurpose::Login);
        $codeOfA = $this->lastSentCode;

        $this->assertFalse($service->verifyCode(self::PHONE, $codeOfA, 'challenge-b', PhoneCodePurpose::Login));
        $this->assertFalse($service->verifyCode(self::PHONE, $codeOfA, $this->session, PhoneCodePurpose::Login));
        $this->assertFalse($service->verifyCode(self::PHONE, $codeOfA, 'challenge-a', PhoneCodePurpose::AccountPhone));
        $this->assertTrue($service->verifyCode(self::PHONE, $codeOfA, 'challenge-a', PhoneCodePurpose::Login));
        $this->assertFalse($service->verifyCode(self::PHONE, $codeOfA, 'challenge-a', PhoneCodePurpose::Login));
    }

    public function test_a_session_bound_code_cannot_be_verified_with_a_challenge_id(): void
    {
        $service = app(PhoneCodeService::class);
        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);

        $this->assertFalse($service->verifyCode(self::PHONE, $this->lastSentCode, 'challenge-a', PhoneCodePurpose::Login));
        $this->assertTrue($service->verifyCode(self::PHONE, $this->lastSentCode, $this->session, PhoneCodePurpose::Login));
    }

    public function test_the_resend_wait_and_the_attempts_are_counted_per_challenge_id(): void
    {
        config(['login.sms.resend_seconds' => 60]);
        $service = app(PhoneCodeService::class);

        $this->assertSame(PhoneCodeSendStatus::Sent, $service->sendCode(self::PHONE, 'challenge-a', PhoneCodePurpose::Login));
        $this->assertSame(PhoneCodeSendStatus::ResendWait, $service->sendCode(self::PHONE, 'challenge-a', PhoneCodePurpose::Login));
        $this->assertGreaterThan(0, $service->resendSecondsRemaining(self::PHONE, 'challenge-a', PhoneCodePurpose::Login));
        $this->assertSame(0, $service->resendSecondsRemaining(self::PHONE, 'challenge-b', PhoneCodePurpose::Login));
    }

    public function test_wrong_guesses_in_another_session_do_not_use_up_the_owners_attempts(): void
    {
        $service = app(PhoneCodeService::class);
        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);
        $ownersCode = $this->lastSentCode;
        $otherSession = $this->newSession();
        $service->sendCode(self::PHONE, $otherSession, PhoneCodePurpose::Login);

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $service->verifyCode(self::PHONE, $ownersCode === '000000' ? '111111' : '000000', $otherSession, PhoneCodePurpose::Login);
        }

        $this->assertTrue($service->verifyCode(self::PHONE, $ownersCode, $this->session, PhoneCodePurpose::Login));
    }

    public function test_a_code_is_accepted_only_in_the_session_and_for_the_purpose_it_was_requested_for(): void
    {
        $service = app(PhoneCodeService::class);
        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);

        $this->assertFalse($service->verifyCode(self::PHONE, $this->lastSentCode, $this->newSession(), PhoneCodePurpose::Login));
        $this->assertFalse($service->verifyCode(self::PHONE, $this->lastSentCode, $this->session, PhoneCodePurpose::AccountPhone));
        $this->assertTrue($service->verifyCode(self::PHONE, $this->lastSentCode, $this->session, PhoneCodePurpose::Login));
    }

    public function test_the_resend_wait_applies_only_to_the_session_that_requested_the_code(): void
    {
        config(['login.sms.resend_seconds' => 60]);
        $service = app(PhoneCodeService::class);
        $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login);

        $this->assertSame(PhoneCodeSendStatus::ResendWait, $service->sendCode(self::PHONE, $this->session, PhoneCodePurpose::Login));
        $this->assertSame(PhoneCodeSendStatus::Sent, $service->sendCode(self::PHONE, $this->newSession(), PhoneCodePurpose::Login));
    }

    private function wrongCode(): string
    {
        return $this->lastSentCode === '000000' ? '111111' : '000000';
    }

    private function newSession(): Session
    {
        return new Store('test', new ArraySessionHandler(120));
    }
}
