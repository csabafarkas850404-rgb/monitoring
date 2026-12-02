<?php

namespace App\Contracts;

use App\DTOs\BillingCustomerData;
use App\DTOs\ProviderInvoiceResult;
use App\Exceptions\InvoiceProviderException;
use DateTimeInterface;

/**
 * Capability interface a nem idempotens kiállítás (pl. Billingo
 * createDocument) kettőzése ellen: ha egy kiállítási kérés válasza nem
 * érkezik meg (timeout, 5xx), de a provider közben kiállította a
 * dokumentumot, egy egyszerű újrapróbálás egy második, a NAV-nak is
 * bejelentett számlát állítana ki. Lásd InvoiceService::createAtProvider().
 *
 * A provider minden dokumentumra ráírja a hívó hivatkozási kulcsából képzett
 * jelölőt (createInvoice(): CreateInvoiceData::$idempotencyKey,
 * createPartialCreditNote(): $reference), és egy korábbi, bizonytalan
 * kimenetelű kísérlet után ez alapján megtalálja.
 */
interface InvoiceRecoveryProvider
{
    /**
     * A vevő provider-oldali ügyfele (pl. Billingo partner) - létrehozza, ha
     * még nincs (knownProviderCustomerRef nélkül). A kiállítás ELŐTT külön
     * hívódik, hogy a hívó elmentse, és egy újrapróbálás ugyanazt az ügyfelet
     * használja (és annak dokumentumai között keressen).
     *
     * @throws InvoiceProviderException
     */
    public function ensureCustomer(BillingCustomerData $customer): string;

    /**
     * A $reference kulccsal kiállított dokumentum a $customerRef ügyfél $since
     * óta kiállított dokumentumai között - null, ha nincs ilyen.
     *
     * @throws InvoiceProviderException
     */
    public function findDocumentByReference(string $customerRef, string $reference, DateTimeInterface $since): ?ProviderInvoiceResult;

    /**
     * A $providerInvoiceId számla már létező sztornó-dokumentuma (credit
     * note) - null, ha a számla a providernél még nincs sztornózva. A
     * sztornó (cancelDocument) sem kap idempotency-kulcsot: ha a válasz nem
     * érkezett meg, de a provider elvégezte, egy újrapróbálás egy már
     * sztornózott számlát sztornózna. Ezért a sztornó ELŐTT ezt kell hívni.
     *
     * @param  string|null  $customerRef  a számla ügyfele a providernél, ha ismert
     * @param  DateTimeInterface  $since  a számla kiállításának ideje (a sztornó ennél korábbi nem lehet)
     *
     * @throws InvoiceProviderException ha a számla sztornózva van, de a sztornó-dokumentum nem található
     */
    public function findCancellationDocument(string $providerInvoiceId, ?string $customerRef, DateTimeInterface $since): ?ProviderInvoiceResult;
}
