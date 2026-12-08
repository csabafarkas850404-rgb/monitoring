<?php

namespace App\Domain\Monitoring\Console;

use App\Domain\Monitoring\Models\Referral;
use App\Domain\Monitoring\Services\ReferralService;
use Illuminate\Console\Command;

/**
 * Az ajánlóprogram visszatartott meghívásainak felülvizsgálata. Argumentum nélkül kilistázza a
 * visszatartottakat (az ok és a rögzített összeg), azonosítóval és --approve / --reject kapcsolóval dönt:
 * jóváhagyáskor, ha a meghívott már fizetett, a jutalom azonnal létrejön; elutasítva sosem jár érte.
 */
class ReviewReferralsCommand extends Command
{
    protected $signature = 'referrals:review {id? : A meghívás azonosítója} {--approve : Jóváhagyás} {--reject : Elutasítás}';

    protected $description = 'Az ajánlóprogram visszatartott (gyanús vagy plafon feletti) meghívásainak listázása és elbírálása.';

    public function handle(ReferralService $referrals): int
    {
        $id = $this->argument('id');

        if ($id === null) {
            return $this->list();
        }

        if ($this->option('approve') === $this->option('reject')) {
            $this->error('Add meg pontosan az egyiket: --approve vagy --reject.');

            return self::FAILURE;
        }

        $referral = Referral::query()->whereNotNull('flagged_reason')->whereNull('reviewed_at')->find((int) $id);

        if ($referral === null) {
            $this->error('Nincs ilyen, felülvizsgálatra váró meghívás.');

            return self::FAILURE;
        }

        $result = $referrals->review($referral, (bool) $this->option('approve'));
        $this->info($this->option('approve')
            ? ($result->rewarded_at !== null ? 'Jóváhagyva, a jutalom létrejött.' : 'Jóváhagyva (a meghívott még nem fizetett).')
            : 'Elutasítva.');

        return self::SUCCESS;
    }

    private function list(): int
    {
        $held = Referral::query()->with(['referrer', 'referred'])->whereNotNull('flagged_reason')->whereNull('reviewed_at')->orderBy('id')->get();

        if ($held->isEmpty()) {
            $this->info('Nincs felülvizsgálatra váró meghívás.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Meghívó', 'Meghívott', 'Ok', 'Rögzített összeg'], $held->map(fn (Referral $referral): array => [
            $referral->id,
            $referral->referrer->email ?? '-',
            $referral->referred->email ?? '-',
            $referral->flagged_reason,
            $referral->reward_amount === null ? 'még nem fizetett' : $referral->reward_amount.' '.$referral->reward_currency,
        ])->all());

        return self::SUCCESS;
    }
}
