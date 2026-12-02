<?php

namespace App\Console\Commands;

use App\Mail\ErrorAdminSummaryMail;
use App\Models\ReportedError;
use App\Support\ErrorReporting\SummaryWindow;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Ütemezett (alapból 10 percenkénti) összesítő: az utolsó sikeres összefoglaló óta rögzített új hibák és a visszatérők,
 * vagyis a lezárt, majd újra előfordult (újranyílt) hibák (reported_errors). Ütemezve
 * alapból fut, az ERROR_REPORTER_COMMANDS_ENABLED=false kapcsolja ki (lásd routes/console.php);
 * MAIL_ERROR_ADDRESSES nélkül nem küld semmit. A címzett ugyanaz, mint minden más
 * üzemeltetési riasztásnál (lejáratok, számla-egyeztetés, napi összefoglaló):
 * config('mail.error_addresses') - korábban egy külön, sehol be nem állított
 * ERROR_REPORTER_ADMIN_EMAIL (alapból admin@example.com) volt.
 */
final class SendErrorSummaryCommand extends Command
{
    private const string NEW_ERRORS_WINDOW = 'error_summary:new';

    private const string REOPENED_ERRORS_WINDOW = 'error_summary:reopened';

    protected $signature = 'error-reporter:send-summary';

    protected $description = 'Az utolsó összefoglaló óta rögzített új és újranyílt hibák számát e-mailben elküldi a MAIL_ERROR_ADDRESSES címzetteknek.';

    public function handle(): int
    {
        $recipients = config('mail.error_addresses', []);

        if ($recipients === []) {
            $this->comment('MAIL_ERROR_ADDRESSES nincs beállítva - nincs teendő.');

            return self::SUCCESS;
        }

        // Az ablak a legutóbb sikeresen lezárt ablak végétől a futás percre igazított
        // indulásáig tart, [$since, $until) (lásd SummaryWindow): nem hagy rést és nem számol
        // kétszer, és egy kimaradt futás sorai a következő levélbe kerülnek. Az új és az
        // újranyílt hibáknak külön a watermarkja, hogy a második levél sikertelensége az
        // elsőt ne küldje el újra.
        $window = app(SummaryWindow::class);

        if ($newWindow = $window->resolve(self::NEW_ERRORS_WINDOW)) {
            [$since, $until] = $newWindow;
            $newCount = ReportedError::where('created_at', '>=', $since)->where('created_at', '<', $until)->count();

            if ($newCount > 0) {
                Mail::to($recipients)->send(new ErrorAdminSummaryMail(__('error-reporter.summary_new_errors_title'), $newCount));
            }

            $window->commit(self::NEW_ERRORS_WINDOW, $until);
        }

        if ($reopenedWindow = $window->resolve(self::REOPENED_ERRORS_WINDOW)) {
            [$since, $until] = $reopenedWindow;
            // Az újonnan létrejött sor reopened_at-je üres, így egy hiba nem számít kétszer.
            $reopenedCount = ReportedError::where('reopened_at', '>=', $since)->where('reopened_at', '<', $until)->count();

            if ($reopenedCount > 0) {
                Mail::to($recipients)->send(new ErrorAdminSummaryMail(__('error-reporter.summary_reopened_errors_title'), $reopenedCount));
            }

            $window->commit(self::REOPENED_ERRORS_WINDOW, $until);
        }

        return self::SUCCESS;
    }
}
