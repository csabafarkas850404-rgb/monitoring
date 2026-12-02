<?php

namespace App\Console\Commands;

use App\Mail\ErrorAdminSummaryMail;
use App\Models\ErrorSubscription;
use App\Support\ErrorReporting\SummaryWindow;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Ütemezett (alapból 10 percenkénti) összesítő: az utolsó sikeres összefoglaló óta beérkezett hibaértesítő feliratkozások (error_subscriptions). Ütemezve alapból fut,
 * az ERROR_REPORTER_COMMANDS_ENABLED=false kapcsolja ki (lásd routes/console.php). A címzett ugyanaz, mint minden más
 * üzemeltetési riasztásnál (lejáratok, számla-egyeztetés, napi összefoglaló):
 * config('mail.error_addresses') - korábban egy külön, sehol be nem állított
 * ERROR_REPORTER_ADMIN_EMAIL (alapból admin@example.com) volt.
 */
final class SendSubscriptionSummaryCommand extends Command
{
    private const string WINDOW = 'subscription_summary';

    protected $signature = 'error-reporter:send-sub-summary';

    protected $description = 'Az utolsó összefoglaló óta beérkezett hibaértesítő feliratkozások számát e-mailben elküldi a MAIL_ERROR_ADDRESSES címzetteknek.';

    public function handle(): int
    {
        $recipients = config('mail.error_addresses', []);

        if ($recipients === []) {
            $this->comment('MAIL_ERROR_ADDRESSES nincs beállítva - nincs teendő.');

            return self::SUCCESS;
        }

        // Az ablak a legutóbb sikeresen lezárt ablak végétől a futás percre igazított
        // indulásáig tart, [$since, $until), lásd SendErrorSummaryCommand és SummaryWindow.
        $window = app(SummaryWindow::class);
        $resolved = $window->resolve(self::WINDOW);

        if ($resolved === null) {
            return self::SUCCESS;
        }

        [$since, $until] = $resolved;
        $count = ErrorSubscription::where('created_at', '>=', $since)->where('created_at', '<', $until)->count();

        if ($count > 0) {
            Mail::to($recipients)->send(new ErrorAdminSummaryMail(__('error-reporter.summary_new_subscriptions_title'), $count));
        }

        $window->commit(self::WINDOW, $until);

        return self::SUCCESS;
    }
}
