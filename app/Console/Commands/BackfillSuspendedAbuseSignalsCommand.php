<?php

namespace App\Console\Commands;

use App\Enums\AbuseSignalKind;
use App\Models\AbuseBlocklistEntry;
use App\Models\User;
use App\Services\AbuseSignalService;
use Illuminate\Console\Command;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;

/**
 * Egyszeri feltöltés a visszaélés elleni jelek bevezetése ELŐTT felfüggesztett
 * fiókokra: a felfüggesztéskor keletkező blocklist-bejegyzések (lásd
 * AbuseSignalService::blockOnSuspension()) náluk még nem jöttek létre.
 *
 * Minden jelenleg felfüggesztett, nem törölt fióknál a tiltott bejegyzésbe
 * másolja az e-mail-címet, a már tárolt kártya-/telefon-jeleket és a fiók aktuális igazolt telefonszámát. A --with-stripe
 * kapcsolóval előbb lekéri a Stripe-tól a fiókhoz CSATOLT kártyák ujjlenyomatát is
 * (a korábbi, már lecsatolt kártyák nem érhetők el). Idempotens, bármikor
 * újrafuttatható; --dry-run csak számol, nem ír.
 *
 * Már TÖRÖLT, felfüggesztett fiókokra nem alkalmazható (az e-mailjük
 * anonimizált); a kártya-jel csak annak van, akinek a bevezetés után volt fizetése
 * legalább egyszer belépett.
 */
class BackfillSuspendedAbuseSignalsCommand extends Command
{
    protected $signature = 'abuse:backfill-suspended {--with-stripe : A Stripe-tól is lekéri a fiókhoz csatolt kártyák ujjlenyomatát} {--dry-run : Csak számol, nem ír}';

    protected $description = 'A bevezetés előtt felfüggesztett fiókok e-mail-, kártya- és telefon-jeleit a tiltott blocklistre másolja.';

    public function handle(AbuseSignalService $abuseSignals): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $withStripe = (bool) $this->option('with-stripe');
        $entriesBefore = AbuseBlocklistEntry::count();
        $suspended = 0;
        $cardsFetched = 0;

        User::whereNotNull('suspended_at')->orderBy('id')->each(function (User $user) use ($abuseSignals, $dryRun, $withStripe, &$suspended, &$cardsFetched): void {
            $suspended++;

            if ($withStripe && $user->hasStripeId()) {
                $cardsFetched += $this->fetchCardFingerprints($user, $abuseSignals, $dryRun);
            }

            if (! $dryRun) {
                $abuseSignals->blockOnSuspension($user);
            }
        });

        $this->info("Felfüggesztett fiók: {$suspended}.");

        if ($withStripe) {
            $this->info("Stripe-tól lekért kártya-ujjlenyomat: {$cardsFetched}.");
        }

        if ($dryRun) {
            $this->warn('Próbafutás (--dry-run): semmi nem íródott.');
        } else {
            $this->info('Új tiltott bejegyzés: '.(AbuseBlocklistEntry::count() - $entriesBefore).'.');
        }

        return self::SUCCESS;
    }

    private function fetchCardFingerprints(User $user, AbuseSignalService $abuseSignals, bool $dryRun): int
    {
        try {
            $paymentMethods = Cashier::stripe()->paymentMethods->all(['customer' => $user->stripe_id, 'type' => 'card']);
        } catch (ApiErrorException $e) {
            $this->warn("A(z) #{$user->id} fiók kártyái nem kérhetők le: ".$e->getMessage());

            return 0;
        }

        $count = 0;

        foreach ($paymentMethods->data as $paymentMethod) {
            $fingerprint = $paymentMethod->card->fingerprint ?? null;

            if (is_string($fingerprint) && $fingerprint !== '') {
                $count++;

                if (! $dryRun) {
                    $abuseSignals->record($user, AbuseSignalKind::Card, $fingerprint);
                }
            }
        }

        return $count;
    }
}
