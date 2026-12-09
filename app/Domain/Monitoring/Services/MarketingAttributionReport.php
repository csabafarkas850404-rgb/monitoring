<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Models\SignupAttribution;
use Illuminate\Support\Collection;

/**
 * A regisztrációk csatornánkénti összesítője az admin felületre: forrás, médium és kampány szerint hány
 * regisztráló jött, és közülük hányan fizetnek most (aktív vagy próbaidős Stripe-előfizetés). Ebből látszik,
 * melyik posztolás, outreach vagy partner hozott ténylegesen ügyfelet.
 */
class MarketingAttributionReport
{
    public const int MAX_ROWS = 200;

    /**
     * @return Collection<int, \stdClass> Soronként: source, medium, campaign, signups, paying.
     */
    public function rows(?int $days): Collection
    {
        /** @var Collection<int, \stdClass> $rows */
        $rows = SignupAttribution::query()
            ->when($days !== null, fn ($query) => $query->where('created_at', '>=', now()->subDays((int) $days)))
            ->selectRaw(
                'source, medium, campaign, count(*) as signups, sum(case when exists ('
                .'select 1 from subscriptions where subscriptions.user_id = signup_attributions.user_id '
                ."and subscriptions.stripe_status in ('active', 'trialing')) then 1 else 0 end) as paying"
            )
            ->groupBy('source', 'medium', 'campaign')
            ->orderByDesc('signups')
            ->orderBy('source')
            ->limit(self::MAX_ROWS)
            ->toBase()
            ->get()
            ->map(fn ($row): \stdClass => (object) [
                'source' => (string) $row->source,
                'medium' => is_string($row->medium) ? $row->medium : null,
                'campaign' => is_string($row->campaign) ? $row->campaign : null,
                'signups' => (int) $row->signups,
                'paying' => (int) $row->paying,
            ]);

        return $rows;
    }
}
