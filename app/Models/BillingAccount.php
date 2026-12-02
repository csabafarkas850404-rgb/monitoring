<?php

namespace App\Models;

use App\Casts\BillingAddressCast;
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
        'tax_number',
        'email',
        'billing_address',
        'provider_customer_refs',
    ];

    protected function casts(): array
    {
        return [
            'billing_address' => BillingAddressCast::class,
            'provider_customer_refs' => 'array',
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
        return filled($this->name) && $this->billing_address !== null;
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
        if ($this->isDirty(['name', 'tax_number', 'email'])) {
            return true;
        }

        if (! $this->isDirty('billing_address')) {
            return false;
        }

        return $this->getOriginal('billing_address')?->toArray() !== $this->billing_address?->toArray();
    }
}
