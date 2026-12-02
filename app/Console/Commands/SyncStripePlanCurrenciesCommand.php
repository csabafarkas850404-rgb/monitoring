<?php

namespace App\Console\Commands;

use App\Contracts\PurchasablePlan;
use App\Services\LocalizedPriceService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;
use Stripe\Price;
use Throwable;

/**
 * Egyszeri (kézzel indítandó) parancs, ami biztosítja, hogy MINDEN
 * vásárolható csomaghoz (App\Enums\SubscriptionPlan - "match-csomag", és
 * App\Enums\EventInvitePlan - "esemény-meghívás csomag", lásd
 * config('stripe-products.ladders')) legyen Stripe Product+Price, ÉS hogy
 * azon a Price-on be legyen állítva a config('stripe-products.
 * target_currencies') (jelenleg EUR/USD) "currency_options" mezője is -
 * ez utóbbi teszi lehetővé, hogy a /payment oldal (lásd
 * App\Services\LocalizedPriceService::fetchFromStripe()) ténylegesen más
 * pénznemben mutassa az árat, ne csak a HUF alap-összegre essen vissza.
 *
 * A "kérdezd le, mi van már feltöltve" lépést a parancs saját maga végzi
 * (fetchExistingPrices()): a config-ban beállított price ID-k MELLETT a
 * Stripe-on lévő termékek NEVE alapján is megpróbál egyezést találni
 * (matchByProductName()) - így egy korábbi, félbeszakadt futás (pl. a user
 * elfelejtette a létrehozott price ID-t a .env-be másolni) nem hoz létre
 * duplikált terméket egy újrafuttatáskor.
 *
 * Semmilyen Stripe-hívás (Product/Price létrehozás, currency_options
 * frissítés) nem történik anélkül, hogy előbb egy teljes előnézeti
 * táblázatot ne mutatna, és (a --force nélkül) explicit megerősítést ne
 * kérne - Stripe Price-ot ugyanis nem lehet törölni, csak archiválni,
 * tehát egy véletlen duplikálás nem "olcsón" visszavonható hiba.
 */
class SyncStripePlanCurrenciesCommand extends Command
{
    protected $signature = 'stripe:sync-plan-prices
        {--force : Megerősítő kérdés nélkül végrehajtja a Stripe-hívásokat}
        {--dry-run : Csak megmutatja, mit tenne, Stripe-hívás (még megerősítés utáni sem) nélkül}
        {--refresh : A már beállított currency_option-öket is újraszámolja a mai árfolyammal (alapból csak a HIÁNYZÓ pénznemeket tölti ki)}';

    protected $description = 'Minden vásárolható csomaghoz létrehozza a hiányzó Stripe Product/Price-t, és beállítja rajtuk az EUR/USD currency_options-t a mai árfolyam alapján.';

    /**
     * Az adott futás során lekérdezett ÖSSZES Stripe Price, terméknévvel
     * együtt (lásd fetchExistingPrices()) - csak egyszer töltjük be, utána
     * ebből dolgozik a matchByProductName() minden csomagnál.
     */
    private ?Collection $existingPrices = null;

    private LocalizedPriceService $priceService;

    public function handle(LocalizedPriceService $priceService): int
    {
        $this->priceService = $priceService;

        if (blank(config('cashier.secret'))) {
            $this->error('Nincs beállítva STRIPE_SECRET (.env) - Stripe API hívás nélkül a parancs nem tud futni.');

            return self::FAILURE;
        }

        $rates = $this->fetchExchangeRates();

        if ($rates === null) {
            return self::FAILURE;
        }

        $this->info(sprintf(
            'Mai árfolyam (forrás: %s): 1 HUF = %s EUR, 1 HUF = %s USD.',
            config('stripe-products.exchange_rate_api_url'),
            number_format($rates['EUR'], 6, ',', ' '),
            number_format($rates['USD'], 6, ',', ' '),
        ));

        $this->existingPrices = $this->fetchExistingPrices();

        $rows = $this->buildPlanRows($rates);

        $this->renderPreviewTable($rows);

        $actionable = $rows->filter(fn (array $row) => $this->needsAction($row));

        if ($actionable->isEmpty()) {
            $this->info('Minden csomaghoz létezik Stripe price, és mindegyiken be van állítva az összes céldeviza - nincs teendő.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->comment('--dry-run: a fenti változtatások közül egy sem lett végrehajtva.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Végrehajtsam a fenti változtatásokat a Stripe-on (élő API hívások, HUF alapú Price-oknál nem visszavonható létrehozás)?', false)) {
            $this->comment('Megszakítva - nem történt Stripe-hívás.');

            return self::SUCCESS;
        }

        $results = $actionable->map(fn (array $row) => $this->applyRow($row));

        $this->renderResultsTable($results);
        $this->printEnvHints($results);

        return self::SUCCESS;
    }

    /**
     * @return array{EUR: float, USD: float}|null 1 HUF hány egység az adott
     *                                            pénznemből (HUF -> currency árfolyam), vagy null hiba esetén.
     */
    private function fetchExchangeRates(): ?array
    {
        $targetCurrencies = config('stripe-products.target_currencies');

        try {
            $response = Http::timeout(10)->get(config('stripe-products.exchange_rate_api_url'), [
                'from' => 'HUF',
                'to' => implode(',', $targetCurrencies),
            ]);
        } catch (Throwable $e) {
            $this->error('Nem sikerült elérni az árfolyam-szolgáltatást: '.$e->getMessage());

            return null;
        }

        if (! $response->successful()) {
            $this->error("Az árfolyam-szolgáltatás hibás választ adott (HTTP {$response->status()}).");

            return null;
        }

        $rates = $response->json('rates', []);
        $missing = array_diff($targetCurrencies, array_keys($rates));

        if ($missing !== []) {
            $this->error('Hiányzó árfolyam a válaszból: '.implode(', ', $missing));

            return null;
        }

        $result = [];

        foreach ($targetCurrencies as $currency) {
            $result[$currency] = (float) $rates[$currency];
        }

        return $result;
    }

    /**
     * Az egész Stripe fiókban jelenleg létező összes Price, kiterjesztett
     * termék-adattal és currency_options-szal - a matchByProductName()
     * ebből próbál egyezést találni akkor is, ha a hozzá tartozó price ID
     * nincs (még) beállítva a .env-ben.
     */
    private function fetchExistingPrices(): Collection
    {
        $prices = collect();
        $startingAfter = null;

        do {
            $params = ['limit' => 100, 'expand' => ['data.product', 'data.currency_options']];

            if ($startingAfter) {
                $params['starting_after'] = $startingAfter;
            }

            $page = Cashier::stripe()->prices->all($params);
            $prices = $prices->concat($page->data);
            $startingAfter = $page->data === [] ? null : end($page->data)->id;
        } while ($page->has_more);

        return $prices;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function buildPlanRows(array $rates): Collection
    {
        $rows = collect();

        foreach (config('stripe-products.ladders') as $ladderKey => $ladder) {
            /** @var class-string<PurchasablePlan> $planClass */
            $planClass = $ladder['plan_class'];

            foreach ($planClass::purchasable() as $plan) {
                $tierKey = $plan->value;
                $tierConfig = $ladder['tiers'][$tierKey] ?? null;

                if ($tierConfig === null) {
                    continue;
                }

                $productName = "{$ladder['product_name_prefix']} - {$plan->label()}";
                $configuredPriceId = $plan->stripePriceId();

                $existingPrice = $configuredPriceId
                    ? $this->tryRetrievePrice($configuredPriceId)
                    : $this->matchByProductName($productName);

                $hufMajor = $existingPrice ? $existingPrice->unit_amount / 100 : (float) $tierConfig['amount_huf'];
                $hufMinor = $existingPrice ? $existingPrice->unit_amount : (int) round($hufMajor * 100);

                $rows->push([
                    'ladder_key' => $ladderKey,
                    'ladder_label' => $ladder['product_name_prefix'],
                    'env_prefix' => $ladder['env_prefix'],
                    'tier_key' => $tierKey,
                    'tier_label' => $plan->label(),
                    'product_name' => $productName,
                    'configured_price_id' => $configuredPriceId,
                    'existing_price' => $existingPrice,
                    'huf_major' => $hufMajor,
                    'huf_minor' => $hufMinor,
                    'target_amounts' => $this->computeTargetAmounts($tierConfig, $hufMajor, $rates),
                    'fixed_currencies' => array_keys($tierConfig['amounts'] ?? []),
                    'missing_currencies' => $existingPrice ? $this->missingCurrencies($existingPrice) : array_keys($rates),
                ]);
            }
        }

        return $rows;
    }

    /**
     * A config-ban ('amounts', lásd config/stripe-products.php docblockja)
     * kézzel megadott, fix árat részesíti előnyben - csak a nélküle maradt
     * pénznemeket számolja a mai árfolyamból.
     *
     * @return array<string, int> pénznem => a legkisebb egységben (fillér/cent) kerekített összeg
     */
    private function computeTargetAmounts(array $tierConfig, float $hufMajor, array $rates): array
    {
        $amounts = [];

        foreach ($rates as $currency => $rate) {
            $fixedAmount = $tierConfig['amounts'][$currency] ?? null;

            $amounts[$currency] = $fixedAmount !== null
                ? (int) round($fixedAmount * 100)
                : (int) round($hufMajor * $rate * 100);
        }

        return $amounts;
    }

    private function tryRetrievePrice(string $priceId): ?Price
    {
        try {
            return Cashier::stripe()->prices->retrieve($priceId, ['expand' => ['currency_options']]);
        } catch (ApiErrorException) {
            return null;
        }
    }

    /**
     * A configban beállított price ID hiányában (vagy ha az törölve lett
     * Stripe-on) megpróbál egyezést találni a NEVE alapján egy már meglévő
     * termékkel - csak akkor tekintjük találatnak, ha aktív, HUF alapú,
     * havonta ismétlődő Price-hoz tartozik, hogy ne "kapjunk fel" véletlenül
     * egy máshonnan, más célra létrehozott azonos nevű terméket.
     */
    private function matchByProductName(string $productName): ?Price
    {
        return $this->existingPrices->first(function (Price $price) use ($productName) {
            $product = $price->product;

            return $product
                && ! is_string($product)
                && $product->name === $productName
                && $price->active
                && $price->currency === 'huf'
                && $price->recurring?->interval === 'month';
        });
    }

    /**
     * @return list<string> a target_currencies közül azok, amikhez MÉG
     *                      nincs currency_option beállítva ezen a Price-on.
     */
    private function missingCurrencies(Price $price): array
    {
        $current = $price->currency_options;
        $missing = [];

        foreach (config('stripe-products.target_currencies') as $currency) {
            if (! $current || ! isset($current[strtolower($currency)])) {
                $missing[] = $currency;
            }
        }

        return $missing;
    }

    private function needsAction(array $row): bool
    {
        if ($row['existing_price'] === null) {
            return true;
        }

        return $this->option('refresh') || $row['missing_currencies'] !== [];
    }

    private function renderPreviewTable(Collection $rows): void
    {
        $this->table(
            ['Csomag-létra', 'Szint', 'Price ID', 'HUF/hó', 'EUR/hó', 'USD/hó', 'Teendő'],
            $rows->map(function (array $row) {
                return [
                    $row['ladder_label'],
                    $row['tier_label'],
                    $row['existing_price']?->id ?? '(nincs)',
                    number_format($row['huf_major'], 0, ',', ' ').' HUF',
                    $this->formatCurrencyCell($row, 'EUR'),
                    $this->formatCurrencyCell($row, 'USD'),
                    $this->describeAction($row),
                ];
            })->all()
        );

        if ($rows->contains(fn (array $row) => $row['fixed_currencies'] !== [])) {
            $this->comment('(fix) = config/stripe-products.php-ban kézzel megadott ár, NEM a mai árfolyamból számolt.');
        }
    }

    /**
     * A config-ban ('amounts') kézzel megadott árat "(fix)" jelöléssel
     * különbözteti meg a mai árfolyamból számolttól - lásd computeTargetAmounts().
     */
    private function formatCurrencyCell(array $row, string $currency): string
    {
        $formatted = number_format($row['target_amounts'][$currency] / 100, 2, ',', ' ').' '.$currency;

        return in_array($currency, $row['fixed_currencies'], true) ? "{$formatted} (fix)" : $formatted;
    }

    private function describeAction(array $row): string
    {
        if ($row['existing_price'] === null) {
            return 'ÚJ Product+Price létrehozása (EUR/USD-vel együtt)';
        }

        if ($this->option('refresh')) {
            return 'currency_options ÚJRASZÁMOLÁSA (EUR/USD)';
        }

        if ($row['missing_currencies'] !== []) {
            return 'currency_options hozzáadása: '.implode('/', $row['missing_currencies']);
        }

        return 'nincs teendő (EUR/USD már be van állítva)';
    }

    /**
     * @return array<string, mixed>
     */
    private function applyRow(array $row): array
    {
        if ($row['existing_price'] === null) {
            return $this->createProductAndPrice($row);
        }

        return $this->updateCurrencyOptions($row);
    }

    private function createProductAndPrice(array $row): array
    {
        $product = Cashier::stripe()->products->create([
            'name' => $row['product_name'],
        ]);

        $price = Cashier::stripe()->prices->create([
            'product' => $product->id,
            'currency' => 'huf',
            'unit_amount' => $row['huf_minor'],
            'recurring' => ['interval' => 'month'],
            'currency_options' => $this->currencyOptionsPayload($row, array_keys($row['target_amounts'])),
        ]);

        $this->priceService->forgetCachedPrice($price->id);

        return $row + [
            'action' => 'created',
            'price_id' => $price->id,
            'updated_currencies' => array_keys($row['target_amounts']),
        ];
    }

    /**
     * A Stripe Price::update() currency_options paramétere pénznemenként
     * merge-el, NEM cseréli le a teljes meglévő listát - tehát csak a
     * ténylegesen frissítendő pénznemeket küldjük, a Price-on esetleg már
     * kézzel beállított egyéb currency_option-ök érintetlenül maradnak.
     */
    private function updateCurrencyOptions(array $row): array
    {
        $currenciesToSet = $this->option('refresh')
            ? array_keys($row['target_amounts'])
            : $row['missing_currencies'];

        Cashier::stripe()->prices->update($row['existing_price']->id, [
            'currency_options' => $this->currencyOptionsPayload($row, $currenciesToSet),
        ]);

        $this->priceService->forgetCachedPrice($row['existing_price']->id);

        return $row + [
            'action' => 'updated',
            'price_id' => $row['existing_price']->id,
            'updated_currencies' => $currenciesToSet,
        ];
    }

    /**
     * @param  list<string>  $currencies
     * @return array<string, array{unit_amount: int}>
     */
    private function currencyOptionsPayload(array $row, array $currencies): array
    {
        $payload = [];

        foreach ($currencies as $currency) {
            $payload[strtolower($currency)] = ['unit_amount' => $row['target_amounts'][$currency]];
        }

        return $payload;
    }

    private function renderResultsTable(Collection $results): void
    {
        $this->table(
            ['Csomag-létra', 'Szint', 'Művelet', 'Price ID', 'Frissített pénznemek'],
            $results->map(fn (array $row) => [
                $row['ladder_label'],
                $row['tier_label'],
                $row['action'] === 'created' ? 'létrehozva' : 'frissítve',
                $row['price_id'],
                implode('/', $row['updated_currencies']),
            ])->all()
        );
    }

    /**
     * Az ÚJONNAN létrehozott Price ID-ket a parancs (szándékosan) NEM írja
     * be automatikusan a .env-be - lásd /admin/docs/payment 2.3 pontja, ugyanez
     * a kézi "másold be" munkafolyamat, mint a Stripe Dashboardon kézzel
     * létrehozott Price-oknál.
     */
    private function printEnvHints(Collection $results): void
    {
        $created = $results->where('action', 'created');

        if ($created->isEmpty()) {
            return;
        }

        $this->newLine();
        $this->comment('Másold be az alábbiakat a .env fájlba:');

        foreach ($created as $row) {
            $envKey = $row['env_prefix'].strtoupper($row['tier_key']);
            $this->line("{$envKey}={$row['price_id']}");
        }
    }
}
