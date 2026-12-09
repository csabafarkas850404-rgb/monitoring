<?php

namespace App\Services;

use App\Contracts\InvoiceCancellationProvider;
use App\Contracts\InvoicePartialCreditNoteProvider;
use App\Contracts\InvoicePdfProvider;
use App\Contracts\InvoiceProvider;
use App\Contracts\InvoiceRecoveryProvider;
use App\Contracts\InvoiceSendingProvider;
use App\DTOs\BillingCustomerData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\DTOs\ProviderInvoiceResult;
use App\Enums\InvoicePaymentMethod;
use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Exceptions\InvoiceValidationException;
use App\Support\ExternalApiLog\ExternalApiLog;
use App\Support\ExternalApiLog\LoggingGuzzleMiddleware;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\HandlerStack;
use Swagger\Client\Api\CurrencyApi;
use Swagger\Client\Api\DocumentApi;
use Swagger\Client\Api\PartnerApi;
use Swagger\Client\ApiException;
use Swagger\Client\Configuration;
use Swagger\Client\Model\Document;
use Swagger\Client\Model\DocumentCancellation;
use Swagger\Client\Model\DocumentInsert;
use Swagger\Client\Model\DocumentInsertType;
use Swagger\Client\Model\DocumentLanguage;
use Swagger\Client\Model\DocumentType;
use Swagger\Client\Model\ModificationDocumentInsert;
use Swagger\Client\Model\Partner;
use Swagger\Client\Model\PartnerTaxType;
use Swagger\Client\Model\PartnerUpsert;
use Swagger\Client\Model\PaymentMethod;
use Swagger\Client\Model\SendDocument;

/**
 * Billingo (https://www.billingo.hu) API v3 adapter.
 *
 * Ez az EGYETLEN hely az alkalmazásban, ami ismeri a Billingo API-t (a
 * hivatalos Billingo OpenAPI spec-ből generált Swagger PHP klienst
 * használja, lásd composer.json "deviddev/billingo-api-v3-php-sdk"). Minden
 * más réteg (domain, application service, jobok, controllerek) kizárólag az
 * InvoiceProvider / InvoiceCancellationProvider / InvoicePdfProvider /
 * InvoiceSendingProvider interfészeket ismeri.
 *
 * HTTP hibák tranziens/permanens osztályozása a Billingo válasz HTTP
 * státuszkódja alapján történik (Swagger\Client\ApiException::getCode()) -
 * lásd translateException().
 */
class BillingoInvoiceProvider implements InvoiceCancellationProvider, InvoicePartialCreditNoteProvider, InvoicePdfProvider, InvoiceProvider, InvoiceRecoveryProvider, InvoiceSendingProvider
{
    private const PROVIDER_NAME = 'billingo';

    private DocumentApi $documentApi;

    private PartnerApi $partnerApi;

    private CurrencyApi $currencyApi;

    private readonly int $blockId;

    private readonly ?int $bankAccountId;

    /**
     * Szándékosan NEM validálja itt (a konstruktorban) a config hiányát
     * (pl. üres BILLINGO_API_KEY) - az InvoiceProvider a StripeWebhookController
     * konstruktorán át (InvoiceService-en keresztül) minden webhook-hívásnál
     * feloldásra kerül, így egy itteni throw az EGÉSZ Stripe webhook
     * feldolgozást (a hozzá nem tartozó Cashier-szinkront és DynamoPaymentRecord
     * naplózást is!) blokkolná, ha a Billingo még nincs konfigurálva. A hiányos
     * konfiguráció helyett a tényleges API hívás fog természetes módon hibázni
     * (401/422), amit a translateException() már úgyis lefordít és a
     * CreateInvoiceJob try/catch-ben, aszinkron módon kezel.
     *
     * A $handlerStack csak a tesztekhez kell (egy GuzzleHttp\Handler\MockHandler-
     * rel épített stack, lásd tests/Feature/Billing/BillingoInvoiceProviderTest) -
     * élesben a BillingServiceProvider nem adja át, ilyenkor a Guzzle
     * alapértelmezett stackje épül fel, ugyanúgy, mint egy sima `new Client`.
     */
    public function __construct(array $config, ?HandlerStack $handlerStack = null)
    {
        $configuration = (new Configuration)->setApiKey('X-API-KEY', $config['api_key'] ?? null);
        $client = $this->buildHttpClient(
            $handlerStack ?? HandlerStack::create(),
            (float) ($config['connect_timeout'] ?? 5),
            (float) ($config['timeout'] ?? 30),
        );

        $this->documentApi = new DocumentApi($client, $configuration);
        $this->partnerApi = new PartnerApi($client, $configuration);
        $this->currencyApi = new CurrencyApi($client, $configuration);
        $this->blockId = (int) $config['block_id'];
        $this->bankAccountId = ! empty($config['bank_account_id']) ? (int) $config['bank_account_id'] : null;
    }

    /**
     * Ha a külső API napló aktív (lásd ExternalApiLog::isEnabled()), minden
     * kimenő Billingo-hívást naplóz egy Guzzle middleware-en keresztül -
     * lásd App\Support\ExternalApiLog\LoggingGuzzleMiddleware. Ez a
     * BillingoInvoiceProvider maga singletonként van bekötve (lásd
     * BillingServiceProvider), tehát ez a kliens is csak EGYSZER épül fel a
     * teljes queue worker processz élettartamára - a middleware emiatt
     * SOSEM zár konkrét kérés/job-kontextust a closure-be, mindig lustán
     * oldja fel (lásd a middleware docblockját).
     */
    private function buildHttpClient(HandlerStack $stack, float $connectTimeout, float $timeout): Client
    {
        if (ExternalApiLog::isEnabled()) {
            $stack->push(LoggingGuzzleMiddleware::make(), 'external-api-log');
        }

        // Timeout nélkül (a Guzzle alapértéke 0, azaz végtelen) egy beragadt
        // Billingo-kérés a queue worker job-timeoutjáig fogta a workert.
        return new Client(['handler' => $stack, 'connect_timeout' => $connectTimeout, 'timeout' => $timeout]);
    }

    public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
    {
        $partnerId = (int) $this->ensureCustomer($data->customer);

        $body = new DocumentInsert([
            'partner_id' => $partnerId,
            'block_id' => $this->blockId,
            'bank_account_id' => $this->bankAccountId,
            'type' => DocumentInsertType::INVOICE,
            'fulfillment_date' => $this->localDate($data->fulfillmentDate),
            'due_date' => $this->localDate($data->dueDate),
            'payment_method' => $this->mapPaymentMethod($data->paymentMethod),
            'language' => $this->resolveLanguage($data->language),
            'currency' => $data->currency,
            'conversion_rate' => $this->conversionRateToHuf($data->currency, $data->fulfillmentDate),
            'paid' => $data->paid,
            'comment' => $this->commentWithReference($data->comment, $data->idempotencyKey),
            'items' => array_map($this->mapItem(...), $data->items),
        ]);

        $document = $this->callApi(fn () => $this->documentApi->createDocument($body), __('billing.errors.invoice_creation_failed'));

        return $this->mapDocumentToResult($document, $partnerId);
    }

    public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
    {
        $document = $this->callApi(fn () => $this->documentApi->getDocument($this->toBillingoId($providerInvoiceId)), __('billing.errors.invoice_retrieval_failed'));

        return $this->mapDocumentToResult($document);
    }

    public function cancelInvoice(string $providerInvoiceId, ?string $reason = null): ProviderInvoiceResult
    {
        $body = $reason ? new DocumentCancellation(['cancellation_reason' => $reason]) : null;

        $creditNote = $this->callApi(fn () => $this->documentApi->cancelDocument($this->toBillingoId($providerInvoiceId), $body), __('billing.errors.invoice_cancellation_failed'));

        return $this->mapDocumentToResult($creditNote);
    }

    /**
     * Billingo "módosító/helyesbítő számla" - a create-modification-document
     * végpont (POST /documents/{id}/create-modification-document,
     * Swagger\Client\Model\ModificationDocumentInsert) ELTÉR a
     * cancelInvoice()-tól: az EREDETI dokumentum MELLETT él (nem
     * helyettesítő/sztornó dokumentum), és részlegesen módosítja az
     * összeget - lásd support.billingo.hu/content/959643649. A csökkentést
     * az items negatív unit_price-ú tételével kell jelezni (ezt a hívó
     * fél, InvoiceService::issuePartialCreditNote() állítja elő).
     *
     * Az items itt UGYANAZT a Billingo tétel-sémát (DocumentProductData:
     * name/unit_price/unit_price_type/quantity/unit/vat/comment) várja,
     * mint a createInvoice() által hívott create-document végpont, ezért a
     * mapItem() privát metódus változatlanul újrahasználható.
     *
     * @param  InvoiceItemData[]  $items
     */
    public function createPartialCreditNote(string $providerInvoiceId, array $items, ?string $reference = null): ProviderInvoiceResult
    {
        $body = new ModificationDocumentInsert(array_filter([
            'items' => array_map($this->mapItem(...), $items),
            'comment' => $reference === null ? null : $this->commentWithReference(null, $reference),
        ], fn (mixed $value): bool => $value !== null));

        $document = $this->callApi(fn () => $this->documentApi->createModificationDocument($body, $this->toBillingoId($providerInvoiceId)), __('billing.errors.invoice_partial_credit_note_failed'));

        return $this->mapDocumentToResult($document);
    }

    /**
     * A Billingo a kiállítás után néhány másodpercig még generálja a PDF-et -
     * ezalatt 202 Accepted-del és egy JSON hibaüzenettel ("Document PDF has
     * not generated yet.") válaszol, amit az SDK (2xx lévén) sikeres
     * válaszként adna vissza. Ezt tranziens hibaként jelezzük, hogy az
     * ArchiveInvoicePdfJob a backoff szerint később újrapróbálja.
     */
    public function downloadPdf(string $providerInvoiceId): string
    {
        [$content, $statusCode] = $this->callApi(fn () => $this->documentApi->downloadDocumentWithHttpInfo($this->toBillingoId($providerInvoiceId)), __('billing.errors.invoice_pdf_failed'));

        if ($statusCode === 202) {
            throw new InvoiceProviderUnavailableException(__('billing.errors.invoice_pdf_failed').' (a PDF még generálódik)');
        }

        return $content;
    }

    public function getPublicUrl(string $providerInvoiceId): ?string
    {
        $result = $this->callApi(fn () => $this->documentApi->getPublicUrl($this->toBillingoId($providerInvoiceId)), __('billing.errors.invoice_public_url_failed'));

        return $result->getPublicUrl();
    }

    public function sendInvoice(string $providerInvoiceId, array $recipientEmails = []): void
    {
        $body = $recipientEmails !== [] ? new SendDocument(['emails' => $recipientEmails]) : null;

        $this->callApi(fn () => $this->documentApi->sendDocument($this->toBillingoId($providerInvoiceId), $body), __('billing.errors.invoice_email_failed'));
    }

    /**
     * Egy időpont dátuma számlázási (budapesti, lásd config/invoicing.php
     * 'timezone') idő szerint. UTC szerint formázva a helyi
     * éjfél utáni egy-két órában (télen egy, nyáron két óra) az előző nap
     * dátuma lenne: az ekkor fizetett számla teljesítési dátuma egy nappal
     * korábbi lett volna.
     */
    private function localDate(DateTimeInterface $moment): string
    {
        return DateTimeImmutable::createFromInterface($moment)
            ->setTimezone(new DateTimeZone((string) config('invoicing.timezone')))
            ->format('Y-m-d');
    }

    /**
     * A számla pénznemének forintárfolyama a teljesítés napjára. Devizás
     * számlán az áfát forintban is fel kell tüntetni (Áfa tv. 80. §), és a
     * NAV-nak is ez megy - korábban fixen 1 volt, így pl. egy EUR-os számla
     * áfája 1 Ft/EUR árfolyammal került a számlára. Az árfolyamot a Billingo
     * árfolyam-végpontja (GET /currencies, MNB-árfolyam) adja; ha nem
     * elérhető, a számla kiállítása tranziens hibával később újrapróbálódik,
     * nem megy ki hibás árfolyammal.
     */
    private function conversionRateToHuf(string $currency, DateTimeInterface $fulfillmentDate): float
    {
        if (strtoupper($currency) === 'HUF') {
            return 1.0;
        }

        $rate = $this->callApi(
            // Az SDK csak \DateTime-ot formáz, a DateTimeImmutable-t nem - ezért szövegként adjuk át.
            fn () => $this->currencyApi->getConversionRate(strtoupper($currency), 'HUF', $this->localDate($fulfillmentDate)),
            __('billing.errors.invoice_creation_failed'),
        );

        $conversionRate = (float) $rate->getConversationRate();

        if ($conversionRate <= 0) {
            throw new InvoiceProviderUnavailableException(__('billing.errors.invoice_creation_failed')." (nincs {$currency}/HUF árfolyam)");
        }

        return $conversionRate;
    }

    /**
     * A Billingo partner: a már ismert (BillingAccount-on megjegyzett) partner,
     * vagy egy új a vevő adataival - lásd InvoiceRecoveryProvider.
     */
    public function ensureCustomer(BillingCustomerData $customer): string
    {
        if ($customer->knownProviderCustomerRef) {
            return $customer->knownProviderCustomerRef;
        }

        // HAS_TAX_NUMBER a MAGYAR adószámot jelenti (a Billingo a magyar formátumot ellenőrzi); a külföldi
        // vevő (EU-s közösségi adószám, EIN, ABN) FOREIGN, az azonosítóval a taxcode mezőben.
        $taxType = match (true) {
            $customer->address->countryCode !== 'HU' => PartnerTaxType::FOREIGN,
            $customer->taxNumber !== null => PartnerTaxType::HAS_TAX_NUMBER,
            default => PartnerTaxType::NO_TAX_NUMBER,
        };

        $body = new PartnerUpsert([
            'name' => $customer->name,
            'address' => [
                'country_code' => $customer->address->countryCode,
                'post_code' => $customer->address->postCode,
                'city' => $customer->address->city,
                'address' => $customer->address->addressLine,
            ],
            'emails' => $customer->emails,
            'taxcode' => $customer->taxNumber ?? '',
            'tax_type' => $taxType,
        ]);

        $partner = $this->callApi(fn () => $this->partnerApi->createPartner($body), __('billing.errors.customer_creation_failed'));

        return (string) $this->extractPartnerId($partner);
    }

    /**
     * A partner $since óta kiállított dokumentumai között a $reference
     * jelölőjét (lásd commentWithReference()) viselő - egy korábbi, bizonytalan
     * kimenetelű kísérlet eredménye (lásd InvoiceRecoveryProvider).
     */
    public function findDocumentByReference(string $customerRef, string $reference, DateTimeInterface $since): ?ProviderInvoiceResult
    {
        $marker = $this->referenceMarker($reference);
        $page = 1;

        do {
            $documents = $this->callApi(
                fn () => $this->documentApi->listDocument(
                    page: $page,
                    per_page: 100,
                    partner_id: (int) $customerRef,
                    // Az SDK csak \DateTime-ot formáz - szövegként adjuk át. A
                    // keresés a számla keltére szűr, ami helyi (budapesti)
                    // dátum: UTC szerint éjfél előtt, helyi idő szerint már
                    // másnap kiállított számlát korábban nem talált meg.
                    start_date: $this->localDate($since),
                    end_date: $this->localDate(now()),
                ),
                __('billing.errors.invoice_retrieval_failed'),
            );

            foreach ($documents->getData() ?? [] as $document) {
                if (str_contains((string) $document->getComment(), $marker)) {
                    return $this->mapDocumentToResult($document, (int) $customerRef);
                }
            }

            $page++;
        } while ($page <= (int) $documents->getLastPage());

        return null;
    }

    /**
     * A számla sztornó-dokumentuma, ha a számla a Billingónál már sztornózva
     * van (Document::cancelled). A sztornó-dokumentumot a partner
     * sztornó-típusú dokumentumai között keressük: az a related_documents
     * között az eredeti számlára hivatkozik. Ha a számla sztornózva van, de
     * ilyen dokumentumot nem találunk, kivételt dobunk - újra sztornózni
     * ilyenkor nem szabad, a számla kézi rendezést igényel.
     */
    public function findCancellationDocument(string $providerInvoiceId, ?string $customerRef, DateTimeInterface $since): ?ProviderInvoiceResult
    {
        $originalId = $this->toBillingoId($providerInvoiceId);
        $original = $this->callApi(fn () => $this->documentApi->getDocument($originalId), __('billing.errors.invoice_retrieval_failed'));

        if (! $original->getCancelled()) {
            return null;
        }

        $partnerId = $customerRef !== null ? (int) $customerRef : $original->getPartner()?->getId();
        $page = 1;

        do {
            $documents = $this->callApi(
                fn () => $this->documentApi->listDocument(
                    page: $page,
                    per_page: 100,
                    partner_id: $partnerId,
                    type: DocumentType::CANCELLATION,
                    start_date: $this->localDate($since),
                    end_date: $this->localDate(now()),
                ),
                __('billing.errors.invoice_retrieval_failed'),
            );

            foreach ($documents->getData() ?? [] as $document) {
                foreach ($document->getRelatedDocuments() ?? [] as $related) {
                    if ((int) $related->getId() === $originalId) {
                        return $this->mapDocumentToResult($document, $partnerId);
                    }
                }
            }

            $page++;
        } while ($page <= (int) $documents->getLastPage());

        throw new InvoiceProviderException(__('billing.errors.invoice_cancellation_document_missing'));
    }

    /**
     * A dokumentum megjegyzésébe írt hivatkozás: a hívó kulcsának rövid
     * kivonata (a nyers kulcs Stripe-azonosítókat tartalmaz, azok ne
     * kerüljenek a vevő számlájára) - ugyanabból a kulcsból mindig ugyanaz.
     */
    private function referenceMarker(string $reference): string
    {
        return 'Ref: '.substr(hash('sha256', $reference), 0, 16);
    }

    private function commentWithReference(?string $comment, string $reference): string
    {
        return trim(($comment ?? '')."\n".$this->referenceMarker($reference));
    }

    /**
     * Az InvoiceItemData::$unitPrice a legkisebb pénznemegységben érkezik
     * (lásd a DTO docblockját - ez a domain-szintű, provider-független
     * szerződés, ugyanaz a konvenció, mint a Stripe API-nál), a Billingo
     * API viszont a szokásos, "nagy" pénznemegységben (tizedestört)
     * várja a unit_price-ot - ezért osztunk itt 100-zal, KIZÁRÓLAG ezen a
     * (Billingo-specifikus) határon. A jelenleg támogatott pénznemek
     * (HUF/EUR/USD/AUD) mindegyike 2 tizedesjegyű a Stripe-nál is - ha
     * valaha zero-decimal pénznem (pl. JPY) kerülne bevezetésre, ezt a
     * osztást pénznem-függővé kell tenni (lásd LocalizedPriceService
     * hasonló döntését).
     */
    private function mapItem(InvoiceItemData $item): array
    {
        return [
            'name' => $item->name,
            'unit_price' => (string) ($item->unitPrice / 100),
            'unit_price_type' => $item->unitPriceType,
            'quantity' => $item->quantity,
            'unit' => $item->unit,
            'vat' => $item->tax->rate,
            // A Billingo API a `comment` mezőt string típusként várja - egy
            // nyers `null` (a jelenlegi hívási helyeken a comment sosincs
            // kitöltve) 422-t okoz ("items.0.comment must be a string").
            'comment' => $item->comment ?? '',
        ];
    }

    /**
     * A CreateInvoiceData::$language a vevő (User::$locale) nyers app-locale
     * kódja (pl. "hu"/"en") - itt, a Billingo-specifikus rétegben ellenőrizzük,
     * hogy ez ténylegesen egy Billingo által ismert dokumentum-nyelv-e (ha az
     * app egy jövőbeli, Billingónál nem támogatott locale-lal bővülne, ne egy
     * nyers 4xx-es Billingo hibával hasaljon el a számla-kiállítás), és csak
     * ekkor esik vissza a config('invoicing.language') alapértékre.
     */
    private function resolveLanguage(?string $language): string
    {
        if ($language !== null && in_array($language, DocumentLanguage::getAllowableEnumValues(), true)) {
            return $language;
        }

        return config('invoicing.language', DocumentLanguage::EN);
    }

    private function mapPaymentMethod(InvoicePaymentMethod $method): string
    {
        return match ($method) {
            InvoicePaymentMethod::Card => PaymentMethod::ONLINE_BANKCARD,
            InvoicePaymentMethod::BankTransfer => PaymentMethod::WIRE_TRANSFER,
            InvoicePaymentMethod::Cash => PaymentMethod::CASH,
            InvoicePaymentMethod::Other => PaymentMethod::OTHER,
        };
    }

    private function mapDocumentToResult(Document $document, ?int $partnerId = null): ProviderInvoiceResult
    {
        return new ProviderInvoiceResult(
            providerInvoiceId: (string) $document->getId(),
            invoiceNumber: $document->getInvoiceNumber(),
            providerStatus: (string) ($document->getPaymentStatus() ?? 'unknown'),
            providerCustomerRef: $partnerId !== null ? (string) $partnerId : null,
            // A Billingo a végösszeget fő egységben (pl. 1990.0 Ft, 9.99 EUR)
            // adja - a saját összegeink legkisebb egységben vannak (lásd mapItem()).
            grossTotal: $document->getGrossTotal() !== null ? (int) round((float) $document->getGrossTotal() * 100) : null,
        );
    }

    private function extractPartnerId(Partner $partner): int
    {
        return (int) $partner->getId();
    }

    private function toBillingoId(string $providerInvoiceId): int
    {
        return (int) $providerInvoiceId;
    }

    /**
     * Minden Billingo API hívás ezen megy át, hogy a hívó KIZÁRÓLAG a saját
     * InvoiceProviderException-hierarchiánkat lássa. Az SDK csak a Guzzle
     * RequestException-t csomagolja ApiException-be - a ConnectException
     * (DNS-hiba, elutasított kapcsolat, cURL timeout) NEM RequestException,
     * ezért az nyersen jönne ki. Ez mindig tranziens (a kérés jellemzően el
     * sem jutott a Billingóig), tehát újrapróbálható.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function callApi(callable $call, string $context): mixed
    {
        try {
            return $call();
        } catch (ApiException $e) {
            throw $this->translateException($e, $context);
        } catch (GuzzleException $e) {
            report($e);

            throw new InvoiceProviderUnavailableException($context, previous: $e);
        }
    }

    /**
     * A Billingo válasz HTTP státuszkódja alapján dönti el, hogy a hiba
     * tranziens (biztonságosan újrapróbálható) vagy permanens - a
     * konkrét Billingo hibaüzenetet/kódot NEM szivárogtatjuk ki az
     * application/domain rétegbe, csak a saját, provider-független
     * kivétel-hierarchiánk egy tagját.
     */
    private function translateException(ApiException $e, string $context): InvoiceProviderException
    {
        $statusCode = $e->getCode();

        $exception = match (true) {
            $statusCode === 404 => new InvoiceNotFoundException($context, previous: $e),
            $statusCode === 0 || $statusCode === 408 || $statusCode === 429 || $statusCode >= 500 => new InvoiceProviderUnavailableException($context, previous: $e),
            $statusCode >= 400 && $statusCode < 500 => new InvoiceValidationException($context, previous: $e),
            default => new InvoiceProviderException($context, previous: $e),
        };

        report($e);

        return $exception;
    }
}
