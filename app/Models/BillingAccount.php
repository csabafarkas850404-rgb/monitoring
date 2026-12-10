<?php

namespace App\Models;

use App\Casts\BillingAddressCast;
use App\Enums\BillingCustomerType;
use App\Services\TaxNumberValidator;
use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A user számlázási profilja (cégnév/magánszemély név, adószám, cím,
 * számlázási e-mail). Külön modell a Usertől, mert:
 * - a User nem feltétlenül tartalmaz jogilag számlaképes adatokat,
 * - egy user számlázási adatai módosulhatnak anélkül, hogy a
 *   felhasználói fiókját érintené.
 */
class BillingAccount extends Model
{
    use HasQueuedAudits;

    protected $fillable = [
        'user_id',
        'name',
        'customer_type',
        'tax_number',
        'vat_verified_at',
        'email',
        'billing_address',
        'provider_customer_refs',
    ];

    protected function casts(): array
    {
        return [
            'billing_address' => BillingAddressCast::class,
            'provider_customer_refs' => 'array',
            'customer_type' => BillingCustomerType::class,
            'vat_verified_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Van-e már ismert ügyfél-referenciánk ehhez a providerhez (pl. Billingo
     * partner_id egy korábbi híváshoz) - elkerülendő a duplikált
     * ügyfél-létrehozást a providernél.
     */
    public function providerCustomerRef(string $provider): ?string
    {
        return $this->provider_customer_refs[$provider] ?? null;
    }

    public function rememberProviderCustomerRef(string $provider, string $ref): void
    {
        $refs = $this->provider_customer_refs ?? [];
        $refs[$provider] = $ref;

        $this->update(['provider_customer_refs' => $refs]);
    }

    public function hasCompleteBillingDetails(): bool
    {
        if (blank($this->name) || $this->billing_address === null) {
            return false;
        }

        // Magyar cégnek a belföldi számlához kötelező az adószám.
        return ! ($this->isCompany() && $this->billing_address->countryCode === 'HU' && blank($this->tax_number));
    }

    /**
     * A Stripe Customerre felviendő tax ID (típus + érték); null, ha nincs (magánszemély, üres azonosító vagy
     * olyan ország, amelyhez a Stripe-nak nincs tax ID típusa). Lásd User::syncStripeTaxId().
     *
     * @return array{type: string, value: string}|null
     */
    public function stripeTaxIdPayload(): ?array
    {
        $country = $this->billing_address?->countryCode;

        if (! $this->isCompany() || $country === null || blank($this->tax_number)) {
            return null;
        }

        $type = app(TaxNumberValidator::class)->stripeType($country);

        // EU-s (nem magyar) közösségi adószám csak megerősítve kerül a Stripe-ra: így egy lejárt vagy a VIES által
        // el nem fogadott szám nem ad fordított adózást a Stripe Tax-nál sem.
        if ($type === 'eu_vat' && $this->vat_verified_at === null) {
            return null;
        }

        return $type === null ? null : ['type' => $type, 'value' => (string) $this->tax_number];
    }

    public function isCompany(): bool
    {
        return $this->customer_type === BillingCustomerType::Company;
    }

    /**
     * Fordított adózás: EU-s (nem magyar) adóalany cég, akinek a közösségi adószámát a VIES megerősítette.
     * Ilyenkor a szolgáltatás teljesítési helye a vevő országa, magyar ÁFA nem kerül a számlára.
     */
    public function isReverseCharge(): bool
    {
        $country = $this->billing_address?->countryCode;

        return $this->isCompany()
            && $country !== null
            && $country !== 'HU'
            && filled($this->tax_number)
            && $this->vat_verified_at !== null
            && app(TaxNumberValidator::class)->isEu($country);
    }

    /**
     * A számlán megjelenő vevőadat (név, adószám, cím, számlázási e-mail)
     * változásakor elfelejti a providernél korábban létrehozott ügyfél
     * hivatkozását (pl. Billingo partner_id): a következő számla a friss
     * adatokkal új ügyfelet hoz létre (lásd BillingoInvoiceProvider::
     * resolvePartnerId()). Korábban az első számla ügyfele örökre megmaradt,
     * így egy név- vagy címváltozás után is a régi adatokkal mentek ki a
     * számlák. A már kiállított számlákat ez nem érinti: azokon a provider a
     * kiállításkori adatot őrzi.
     */
    protected static function booted(): void
    {
        static::saving(function (BillingAccount $account): void {
            if ($account->exists && $account->customerDetailsChanged()) {
                $account->provider_customer_refs = null;
            }
        });
    }

    /**
     * A cím JSON oszlop: a MySQL a beolvasott JSON-t normalizálva adja vissza
     * (kulcssorrend, szóközök), ezért a nyers érték változatlan cím
     * újramentésénél is "dirty" lenne - a címet értékként hasonlítjuk össze.
     */
    private function customerDetailsChanged(): bool
    {
        if ($this->isDirty(['name', 'tax_number', 'email', 'customer_type'])) {
            return true;
        }

        if (! $this->isDirty('billing_address')) {
            return false;
        }

        return $this->getOriginal('billing_address')?->toArray() !== $this->billing_address?->toArray();
    }
}
