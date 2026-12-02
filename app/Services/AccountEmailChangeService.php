<?php

namespace App\Services;

use App\Enums\EmailChangeOutcome;
use App\Models\User;
use App\Notifications\ConfirmEmailChangeNotification;
use App\Notifications\EmailChangedNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Az e-mail-cím cseréje megerősítéssel - a webes AccountController és a mobil
 * API (Api\AccountController) közös szabálya.
 *
 * A csere nem közvetlenül az email oszlopot módosítja: a pending_email-be
 * kerül, amíg a user az ÚJ címére kiküldött aláírt linken meg nem erősíti. A
 * linket a webes account.email.confirm route-ra írjuk alá; az app a link
 * paramétereit az API-n küldi vissza (lásd Api\AccountController::confirmEmail()).
 */
class AccountEmailChangeService
{
    public function __construct(private readonly LoginLinkService $loginLinks) {}

    /**
     * A megerősítő link érvényessége (perc).
     */
    private const int LINK_TTL_MINUTES = 60;

    /**
     * Függő csere indítása és a megerősítő levél az új címre. Ugyanarra a
     * címre egy percen belül ismételt kérés (dupla kattintás) nem küld új levelet.
     */
    public function request(User $user, string $newEmail): void
    {
        // Ugyanarra a címre ismételt kérés rövid ideig (dupla kattintás) nem küld
        // új levelet, utána igen: a lejárt linket így lehet újrakérni.
        if ($newEmail === $user->pending_email
            && ! Cache::add('email_change_request:'.$user->id.':'.sha1($newEmail), true, 60)) {
            return;
        }
        Cache::add('email_change_request:'.$user->id.':'.sha1($newEmail), true, 60);

        $user->update(['pending_email' => $newEmail]);

        $url = URL::temporarySignedRoute(
            'account.email.confirm',
            now()->addMinutes(self::LINK_TTL_MINUTES),
            ['id' => $user->id, 'hash' => sha1($newEmail)]
        );

        Notification::route('mail', $newEmail)
            ->notify((new ConfirmEmailChangeNotification($url, $user->name))->locale($user->locale));
    }

    /**
     * A csere véglegesítése. A kérés pillanatában érvényes unique-szabály a
     * link 60 perce alatt elavulhat (közben egy másik fiók, akár regisztrációval,
     * lefoglalhatta a címet) - ezt itt külön meg kell nézni, különben a
     * users.email egyedi indexe miatt 500-as hiba lenne. A soft-törölt fiókokat
     * is számoljuk, mert az egyedi index rájuk is vonatkozik. Foglalt címnél a
     * függő cserét is töröljük, mert az már sosem véglegesíthető.
     */
    public function confirm(User $user, string $hash): EmailChangeOutcome
    {
        if (! $user->pending_email || ! hash_equals(sha1($user->pending_email), $hash)) {
            return EmailChangeOutcome::Invalid;
        }

        if (User::withTrashed()->where('email', $user->pending_email)->exists()) {
            $user->update(['pending_email' => null]);

            return EmailChangeOutcome::EmailTaken;
        }

        $oldEmail = $user->email;
        $newEmail = $user->pending_email;

        try {
            $user->update([
                'email' => $newEmail,
                'email_verified_at' => now(),
                'pending_email' => null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // A címet közben más regisztrálta.
            $user->forceFill(['email' => $oldEmail])->syncOriginal();
            $user->update(['pending_email' => null]);

            return EmailChangeOutcome::EmailTaken;
        }

        // A régi címre kiküldött, még élő belépő link ne léptessen be a megváltozott címmel.
        $this->loginLinks->invalidateFor($user);

        // A régi cím tulajdonosa csak így tudhat a cseréről (pl. ha egy
        // ellopott sessionnel cserélték le) - a fiók levelei már az új címre mennek.
        Notification::route('mail', $oldEmail)
            ->notify((new EmailChangedNotification($user->name, EmailChangedNotification::maskEmail($newEmail)))->locale($user->locale));

        return EmailChangeOutcome::Changed;
    }

    public function cancel(User $user): void
    {
        $user->update(['pending_email' => null]);
    }
}
