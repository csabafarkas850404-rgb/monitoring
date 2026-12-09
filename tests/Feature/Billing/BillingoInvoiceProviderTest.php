<?php

namespace Tests\Feature\Billing;

use App\DTOs\BillingAddressData;
use App\DTOs\BillingCustomerData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\DTOs\TaxData;
use App\Enums\InvoicePaymentMethod;
use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Exceptions\InvoiceValidationException;
use App\Services\BillingoInvoiceProvider;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/**
 * A Billingo API-val beszélő adapter - minden más számlázási teszt a
 * FakeInvoiceProvider-t használja, ezért CSAK itt derül ki, ha a kimenő
 * kérés (összeg, adótípus, nyelv, fizetési mód) vagy a hibák tranziens/
 * permanens besorolása elromlik. A Guzzle MockHandler a valódi Swagger
 * SDK-n keresztül kapja a kéréseket, így a szerializálás is a valódi.
 */
class BillingoInvoiceProviderTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{request: RequestInterface}> */
    private array $sentRequests = [];

    private function provider(Response|TransferException ...$responses): BillingoInvoiceProvider
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sentRequests));

        return new BillingoInvoiceProvider(['api_key' => 'test-api-key', 'block_id' => 111, 'bank_account_id' => 222], $stack);
    }

    private function sentRequest(int $index): RequestInterface
    {
        return $this->sentRequests[$index]['request'];
    }

    /**
     * @return array<string, mixed>
     */
    private function sentBody(int $index): array
    {
        return json_decode((string) $this->sentRequest($index)->getBody(), true);
    }

    private function jsonResponse(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
    }

    private function documentResponse(): Response
    {
        return $this->jsonResponse(['id' => 9001, 'invoice_number' => 'BOOK-2026-1', 'payment_status' => 'paid']);
    }

    private function customer(?string $taxNumber = null, string $countryCode = 'HU', ?string $knownProviderCustomerRef = null): BillingCustomerData
    {
        return new BillingCustomerData(
            name: 'Teszt Elek',
            address: new BillingAddressData($countryCode, '1010', 'Budapest', 'Nagy Lajos u. 12.'),
            emails: ['teszt.elek@example.com'],
            taxNumber: $taxNumber,
            knownProviderCustomerRef: $knownProviderCustomerRef,
        );
    }

    private function invoiceData(BillingCustomerData $customer, ?string $language = 'de', string $currency = 'HUF', ?DateTimeImmutable $fulfillmentDate = null, ?DateTimeImmutable $dueDate = null): CreateInvoiceData
    {
        return new CreateInvoiceData(
            idempotencyKey: 'billingo-test',
            customer: $customer,
            items: [new InvoiceItemData('Előfizetés', 1, 'db', 299050, 'gross', new TaxData('27%'))],
            currency: $currency,
            paymentMethod: InvoicePaymentMethod::Card,
            fulfillmentDate: $fulfillmentDate ?? new DateTimeImmutable('2026-10-04'),
            dueDate: $dueDate ?? new DateTimeImmutable('2026-10-12'),
            language: $language,
            paid: true,
        );
    }

    public function test_creating_an_invoice_registers_the_customer_and_sends_the_items_in_major_currency_units(): void
    {
        $provider = $this->provider($this->jsonResponse(['id' => 555]), $this->documentResponse());

        $result = $provider->createInvoice($this->invoiceData($this->customer()));

        $this->assertCount(2, $this->sentRequests);

        $this->assertSame('POST', $this->sentRequest(0)->getMethod());
        $this->assertSame('https://api.billingo.hu/v3/partners', (string) $this->sentRequest(0)->getUri());
        $this->assertSame('test-api-key', $this->sentRequest(0)->getHeaderLine('X-API-KEY'));
        $partner = $this->sentBody(0);
        $this->assertSame('Teszt Elek', $partner['name']);
        $this->assertSame(['country_code' => 'HU', 'post_code' => '1010', 'city' => 'Budapest', 'address' => 'Nagy Lajos u. 12.'], $partner['address']);
        $this->assertSame(['teszt.elek@example.com'], $partner['emails']);
        $this->assertSame('', $partner['taxcode']);

        $this->assertSame('POST', $this->sentRequest(1)->getMethod());
        $this->assertSame('https://api.billingo.hu/v3/documents', (string) $this->sentRequest(1)->getUri());
        $document = $this->sentBody(1);
        $this->assertSame(555, $document['partner_id']);
        $this->assertSame(111, $document['block_id']);
        $this->assertSame(222, $document['bank_account_id']);
        $this->assertSame('invoice', $document['type']);
        $this->assertSame('2026-10-04', $document['fulfillment_date']);
        $this->assertSame('2026-10-12', $document['due_date']);
        $this->assertSame('online_bankcard', $document['payment_method']);
        $this->assertSame('de', $document['language']);
        $this->assertSame('HUF', $document['currency']);
        $this->assertSame(1, $document['conversion_rate']);
        $this->assertTrue($document['paid']);
        $this->assertSame('Ref: db62bfc38c36098e', $document['comment']);
        $this->assertSame(30.0, $this->sentRequests[1]['options']['timeout']);
        $this->assertSame(5.0, $this->sentRequests[1]['options']['connect_timeout']);
        $this->assertSame([[
            'name' => 'Előfizetés',
            'unit_price' => '2990.5',
            'unit_price_type' => 'gross',
            'quantity' => 1,
            'unit' => 'db',
            'vat' => '27%',
            'comment' => '',
        ]], $document['items']);

        $this->assertSame('9001', $result->providerInvoiceId);
        $this->assertSame('BOOK-2026-1', $result->invoiceNumber);
        $this->assertSame('paid', $result->providerStatus);
        $this->assertSame('555', $result->providerCustomerRef);
    }

    /**
     * Egy elveszett válaszú kiállítás után az újrapróbálás a partner
     * dokumentumai között a hivatkozás-jelölő alapján keresi a korábbi számlát.
     */
    public function test_a_document_of_an_earlier_attempt_is_found_by_its_reference(): void
    {
        $provider = $this->provider($this->jsonResponse([
            'data' => [
                ['id' => 9000, 'invoice_number' => 'BOOK-2026-0', 'payment_status' => 'paid', 'comment' => 'Ref: 0000000000000000'],
                ['id' => 9001, 'invoice_number' => 'BOOK-2026-1', 'payment_status' => 'paid', 'comment' => 'Ref: db62bfc38c36098e'],
            ],
            'total' => 2,
            'per_page' => 100,
            'current_page' => 1,
            'last_page' => 1,
        ]));

        // UTC szerint még 4-e, budapesti idő szerint már 5-e (00:30): a
        // keresés a számla (helyi) keltére szűr, a ma kiállított számla 5-i.
        $this->travelTo(new DateTimeImmutable('2026-10-04 22:30:00', new DateTimeZone('UTC')));

        $result = $provider->findDocumentByReference('777', 'billingo-test', new DateTimeImmutable('2026-10-04'));

        $this->assertSame('9001', $result->providerInvoiceId);
        $this->assertSame('BOOK-2026-1', $result->invoiceNumber);
        $query = [];
        parse_str($this->sentRequest(0)->getUri()->getQuery(), $query);
        $this->assertSame(['page' => '1', 'per_page' => '100', 'partner_id' => '777', 'start_date' => '2026-10-04', 'end_date' => '2026-10-05'], $query);
    }

    public function test_no_document_is_found_without_the_reference(): void
    {
        $provider = $this->provider($this->jsonResponse([
            'data' => [['id' => 9000, 'invoice_number' => 'BOOK-2026-0', 'payment_status' => 'paid', 'comment' => 'Ref: 0000000000000000']],
            'total' => 1,
            'per_page' => 100,
            'current_page' => 1,
            'last_page' => 1,
        ]));

        $this->assertNull($provider->findDocumentByReference('777', 'billingo-test', new DateTimeImmutable('2026-10-04')));
    }

    /**
     * Egy elveszett válaszú sztornó után az újrapróbálás a sztornózott
     * számla sztornó-dokumentumát keresi, és nem sztornóz újra.
     */
    public function test_the_cancellation_document_of_an_already_cancelled_invoice_is_found(): void
    {
        $provider = $this->provider(
            $this->jsonResponse(['id' => 9001, 'invoice_number' => 'BOOK-2026-1', 'payment_status' => 'paid', 'cancelled' => true]),
            $this->jsonResponse([
                'data' => [
                    ['id' => 9100, 'invoice_number' => 'BOOK-2026-9', 'payment_status' => 'paid', 'type' => 'cancellation', 'related_documents' => [['id' => 8000, 'invoice_number' => 'X']]],
                    ['id' => 9101, 'invoice_number' => 'BOOK-2026-10', 'payment_status' => 'paid', 'type' => 'cancellation', 'related_documents' => [['id' => 9001, 'invoice_number' => 'BOOK-2026-1']]],
                ],
                'total' => 2, 'per_page' => 100, 'current_page' => 1, 'last_page' => 1,
            ]),
        );

        $result = $provider->findCancellationDocument('9001', '777', new DateTimeImmutable('2026-10-04'));

        $this->assertSame('9101', $result->providerInvoiceId);
        $this->assertCount(2, $this->sentRequests);
        $query = [];
        parse_str($this->sentRequest(1)->getUri()->getQuery(), $query);
        $this->assertSame('cancellation', $query['type']);
        $this->assertSame('777', $query['partner_id']);
    }

    public function test_an_invoice_that_is_not_cancelled_has_no_cancellation_document(): void
    {
        $provider = $this->provider($this->jsonResponse(['id' => 9001, 'invoice_number' => 'BOOK-2026-1', 'payment_status' => 'paid', 'cancelled' => false]));

        $this->assertNull($provider->findCancellationDocument('9001', '777', new DateTimeImmutable('2026-10-04')));
        $this->assertCount(1, $this->sentRequests);
    }

    public function test_a_cancelled_invoice_without_a_findable_cancellation_document_is_an_error_not_a_reason_to_cancel_again(): void
    {
        $provider = $this->provider(
            $this->jsonResponse(['id' => 9001, 'invoice_number' => 'BOOK-2026-1', 'payment_status' => 'paid', 'cancelled' => true]),
            $this->jsonResponse(['data' => [], 'total' => 0, 'per_page' => 100, 'current_page' => 1, 'last_page' => 1]),
        );

        $this->expectException(InvoiceProviderException::class);

        $provider->findCancellationDocument('9001', '777', new DateTimeImmutable('2026-10-04'));
    }

    /**
     * Devizás számlán az áfát forintban is fel kell tüntetni - a teljesítés
     * napjának Billingo (MNB) árfolyamával, nem fix 1-gyel.
     */
    public function test_a_foreign_currency_invoice_carries_the_exchange_rate_of_the_fulfillment_day(): void
    {
        $provider = $this->provider(
            $this->jsonResponse(['from_currency' => 'EUR', 'to_currency' => 'HUF', 'conversation_rate' => 395.12, 'date' => '2026-10-04']),
            $this->documentResponse(),
        );

        $provider->createInvoice($this->invoiceData($this->customer(knownProviderCustomerRef: '777'), currency: 'EUR'));

        $this->assertSame('GET', $this->sentRequest(0)->getMethod());
        $this->assertSame('https://api.billingo.hu/v3/currencies?from=EUR&to=HUF&date=2026-10-04', (string) $this->sentRequest(0)->getUri());
        $document = $this->sentBody(1);
        $this->assertSame('EUR', $document['currency']);
        $this->assertSame(395.12, $document['conversion_rate']);
    }

    /**
     * A Billingo és a NAV a dátumot magyar idő szerint érti: az UTC szerint
     * még 14-én, budapesti idő szerint már 15-én (01:30) történt fizetés
     * teljesítési dátuma és árfolyam-napja 15-e.
     */
    public function test_dates_are_sent_in_budapest_local_time(): void
    {
        $provider = $this->provider(
            $this->jsonResponse(['from_currency' => 'EUR', 'to_currency' => 'HUF', 'conversation_rate' => 395.12, 'date' => '2026-07-15']),
            $this->documentResponse(),
        );
        $utc = new DateTimeZone('UTC');

        $provider->createInvoice($this->invoiceData(
            $this->customer(knownProviderCustomerRef: '777'),
            currency: 'EUR',
            fulfillmentDate: new DateTimeImmutable('2026-07-14 23:30:00', $utc),
            dueDate: new DateTimeImmutable('2026-07-22 23:30:00', $utc),
        ));

        $this->assertSame('https://api.billingo.hu/v3/currencies?from=EUR&to=HUF&date=2026-07-15', (string) $this->sentRequest(0)->getUri());
        $document = $this->sentBody(1);
        $this->assertSame('2026-07-15', $document['fulfillment_date']);
        $this->assertSame('2026-07-23', $document['due_date']);
    }

    public function test_a_foreign_currency_invoice_is_not_issued_without_an_exchange_rate(): void
    {
        $provider = $this->provider($this->jsonResponse(['message' => 'Service Unavailable'], 503));

        try {
            $provider->createInvoice($this->invoiceData($this->customer(knownProviderCustomerRef: '777'), currency: 'EUR'));
            $this->fail('Az árfolyam nélküli devizás számlának nem szabad kiállítódnia.');
        } catch (InvoiceProviderUnavailableException) {
            $this->assertCount(1, $this->sentRequests);
        }
    }

    public function test_a_known_billingo_partner_is_reused_without_registering_the_customer_again(): void
    {
        $provider = $this->provider($this->documentResponse());

        $result = $provider->createInvoice($this->invoiceData($this->customer(knownProviderCustomerRef: '777')));

        $this->assertCount(1, $this->sentRequests);
        $this->assertSame('https://api.billingo.hu/v3/documents', (string) $this->sentRequest(0)->getUri());
        $this->assertSame(777, $this->sentBody(0)['partner_id']);
        $this->assertSame('777', $result->providerCustomerRef);
    }

    /**
     * @return array<string, array{0: ?string, 1: string, 2: string}>
     */
    public static function partnerTaxTypes(): array
    {
        return [
            'hungarian private person' => [null, 'HU', 'NO_TAX_NUMBER'],
            'hungarian company' => ['12345678-1-42', 'HU', 'HAS_TAX_NUMBER'],
            'foreign private person' => [null, 'DE', 'FOREIGN'],
            // A HAS_TAX_NUMBER a magyar adószámot jelenti; a külföldi azonosító FOREIGN, a taxcode mezőben.
            'foreign company' => ['DE123456789', 'DE', 'FOREIGN'],
            'us company' => ['12-3456789', 'US', 'FOREIGN'],
        ];
    }

    #[DataProvider('partnerTaxTypes')]
    public function test_the_partner_tax_type_follows_the_customers_tax_number_and_country(?string $taxNumber, string $countryCode, string $expectedTaxType): void
    {
        $provider = $this->provider($this->jsonResponse(['id' => 555]), $this->documentResponse());

        $provider->createInvoice($this->invoiceData($this->customer($taxNumber, $countryCode)));

        $this->assertSame($expectedTaxType, $this->sentBody(0)['tax_type']);
        $this->assertSame($taxNumber ?? '', $this->sentBody(0)['taxcode']);
    }

    /**
     * Az SDK a nem ismert DocumentLanguage értékre már a kérés előtt
     * InvalidArgumentException-t dobna - a számla-kiállítás ezért egy
     * Billingónál nem létező app-locale (pl. es, ar) miatt nem hasalhat el.
     *
     * @return array<string, array{0: ?string}>
     */
    public static function unsupportedLanguages(): array
    {
        return [
            'app locale unknown to billingo' => ['es'],
            'no locale' => [null],
        ];
    }

    #[DataProvider('unsupportedLanguages')]
    public function test_an_invoice_language_billingo_does_not_support_falls_back_to_the_configured_default(?string $language): void
    {
        config(['invoicing.language' => 'fr']);
        $provider = $this->provider($this->documentResponse());

        $provider->createInvoice($this->invoiceData($this->customer(knownProviderCustomerRef: '777'), $language));

        $this->assertSame('fr', $this->sentBody(0)['language']);
    }

    /**
     * @return array<string, array{0: int, 1: class-string}>
     */
    public static function errorResponses(): array
    {
        return [
            'not found' => [404, InvoiceNotFoundException::class],
            'invalid api key' => [401, InvoiceValidationException::class],
            'validation error' => [422, InvoiceValidationException::class],
            'request timeout' => [408, InvoiceProviderUnavailableException::class],
            'rate limited' => [429, InvoiceProviderUnavailableException::class],
            'server error' => [503, InvoiceProviderUnavailableException::class],
        ];
    }

    /**
     * A jobok erre a besorolásra építenek: az InvoiceProviderUnavailableException
     * újrapróbálást (backoff), minden más InvoiceProviderException azonnali
     * "failed" állapotot jelent (lásd CreateInvoiceJob::handle()).
     */
    #[DataProvider('errorResponses')]
    public function test_billingo_error_responses_are_classified_as_retryable_or_permanent(int $status, string $expectedException): void
    {
        $provider = $this->provider($this->jsonResponse(['error' => ['message' => 'Hiba']], $status));

        $this->expectException($expectedException);

        $provider->retrieveInvoice('9001');
    }

    public function test_a_network_error_without_a_response_is_retryable(): void
    {
        $provider = $this->provider(new RequestException('Connection reset by peer', new Request('GET', 'https://api.billingo.hu/v3/documents/9001')));

        $this->expectException(InvoiceProviderUnavailableException::class);

        $provider->retrieveInvoice('9001');
    }

    /**
     * Az SDK a ConnectException-t (DNS, elutasított kapcsolat, cURL timeout)
     * nem csomagolja ApiException-be - enélkül egy nyers Guzzle-kivétel
     * jutna ki az adapterből.
     */
    public function test_a_connection_failure_is_retryable(): void
    {
        $provider = $this->provider(new ConnectException('cURL error 28: Operation timed out', new Request('GET', 'https://api.billingo.hu/v3/documents/9001')));

        $this->expectException(InvoiceProviderUnavailableException::class);

        $provider->retrieveInvoice('9001');
    }

    public function test_a_pdf_that_is_still_being_generated_is_retryable(): void
    {
        $provider = $this->provider($this->jsonResponse(['error' => ['message' => 'Document PDF has not generated yet.']], 202));

        $this->expectException(InvoiceProviderUnavailableException::class);

        $provider->downloadPdf('9001');
    }

    public function test_a_generated_pdf_is_returned_as_is(): void
    {
        $provider = $this->provider(new Response(200, ['Content-Type' => 'application/pdf'], '%PDF-1.4 számla'));

        $pdf = $provider->downloadPdf('9001');

        $this->assertSame('%PDF-1.4 számla', $pdf);
        $this->assertSame('https://api.billingo.hu/v3/documents/9001/download', (string) $this->sentRequest(0)->getUri());
    }

    public function test_a_partial_credit_note_sends_the_reduction_as_a_negative_major_unit_price(): void
    {
        $provider = $this->provider($this->jsonResponse(['id' => 9002, 'invoice_number' => 'BOOK-2026-2']));

        $result = $provider->createPartialCreditNote('9001', [
            new InvoiceItemData('Előfizetés - részleges visszatérítés', 1, 'db', -175000, 'gross', new TaxData('27%')),
        ]);

        $this->assertSame('https://api.billingo.hu/v3/documents/9001/create-modification-document', (string) $this->sentRequest(0)->getUri());
        $this->assertSame('-1750', $this->sentBody(0)['items'][0]['unit_price']);
        $this->assertSame('9002', $result->providerInvoiceId);
    }

    public function test_cancelling_an_invoice_sends_the_reason(): void
    {
        $provider = $this->provider($this->jsonResponse(['id' => 9003, 'invoice_number' => 'BOOK-2026-3']));

        $result = $provider->cancelInvoice('9001', 'Teljes visszatérítés');

        $this->assertSame('https://api.billingo.hu/v3/documents/9001/cancel', (string) $this->sentRequest(0)->getUri());
        $this->assertSame(['cancellation_reason' => 'Teljes visszatérítés'], $this->sentBody(0));
        $this->assertSame('9003', $result->providerInvoiceId);
    }

    public function test_sending_an_invoice_passes_the_recipient_emails(): void
    {
        $provider = $this->provider($this->jsonResponse(['emails' => ['ugyfel@example.com']]));

        $provider->sendInvoice('9001', ['ugyfel@example.com']);

        $this->assertSame('https://api.billingo.hu/v3/documents/9001/send', (string) $this->sentRequest(0)->getUri());
        $this->assertSame(['emails' => ['ugyfel@example.com']], $this->sentBody(0));
    }

    public function test_the_issued_gross_total_is_returned_in_minor_currency_units(): void
    {
        $provider = $this->provider($this->jsonResponse(['id' => 9001, 'invoice_number' => 'BOOK-2026-1', 'payment_status' => 'paid', 'gross_total' => 2990.5]));

        $result = $provider->createInvoice($this->invoiceData($this->customer(knownProviderCustomerRef: '555')));

        $this->assertSame(299050, $result->grossTotal);
    }
}
