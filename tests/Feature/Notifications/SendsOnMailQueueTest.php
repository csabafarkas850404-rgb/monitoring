<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\ConfirmEmailChangeNotification;
use App\Notifications\IdentityConfirmationCodeNotification;
use App\Notifications\LoginLinkNotification;
use App\Notifications\MfaEmailCodeNotification;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use App\Support\Queues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A user által a képernyő előtt várt levelek a saját "mail" queue-n,
 * titkosított payloaddal mennek ki - nem a webkérésben (ahol egy SES-fojtás
 * a belépést akasztaná meg) és nem a default sor tömegjobjai mögött. Lásd
 * App\Support\Queues::MAIL.
 */
class SendsOnMailQueueTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: \Closure(): Notification}>
     */
    public static function waitedForMails(): array
    {
        return [
            'belépési link' => [fn () => new LoginLinkNotification('https://monitoring.test/login/link/abc', 15)],
            'MFA-kód' => [fn () => new MfaEmailCodeNotification('123456', 10)],
            'azonosító kód' => [fn () => new IdentityConfirmationCodeNotification('654321', 10)],
            'email-aktiválás' => [fn () => new VerifyEmailQueued('https://monitoring.test/email/verify/1/hash')],
            'jelszó-visszaállítás' => [fn () => new ResetPasswordQueued('reset-token')],
            'email-csere' => [fn () => new ConfirmEmailChangeNotification('https://monitoring.test/account/email/confirm', 'Teszt Elek')],
        ];
    }

    /**
     * @param  \Closure(): Notification  $makeNotification
     */
    #[DataProvider('waitedForMails')]
    public function test_waited_for_mail_is_queued_encrypted_on_the_mail_queue(\Closure $makeNotification): void
    {
        $user = User::factory()->create();
        $notification = $makeNotification();
        Queue::fake([SendQueuedNotifications::class]);

        $user->notify($notification);

        Queue::assertPushedOn(
            Queues::MAIL,
            SendQueuedNotifications::class,
            fn (SendQueuedNotifications $job) => $notification::class === $job->notification::class && $job->shouldBeEncrypted,
        );
    }
}
