<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_account_id')->constrained()->cascadeOnDelete();

            // Idempotencia: az üzleti eseményhez (pl. Stripe invoice/checkout session id)
            // kötött, egyedi kulcs - ez akadályozza meg, hogy egy duplán lefutó
            // webhook/queue job két számlát hozzon létre ugyanarra az eseményre.
            $table->string('idempotency_key')->unique();

            $table->string('type')->default('invoice'); // App\Enums\InvoiceType
            $table->foreignId('related_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();

            $table->string('provider'); // pl. "billingo"
            $table->string('provider_invoice_id')->nullable()->unique();
            $table->string('provider_customer_ref')->nullable();
            $table->string('provider_status')->nullable();
            // A provider-oldali kiállítás (pl. Billingo createDocument) utolsó
            // kísérletének ideje - ha ez megvan, de provider_invoice_id még nincs,
            // a kísérlet kimenetele bizonytalan, és az újrapróbálás előbb a
            // providernél keresi a dokumentumot (lásd InvoiceService::createAtProvider()).
            $table->timestamp('provider_attempted_at')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('public_url')->nullable();
            // Az archivált PDF útvonala (lásd App\Jobs\ArchiveInvoicePdfJob).
            $table->string('pdf_path')->nullable();

            $table->string('status')->default('pending'); // App\Enums\InvoiceStatus
            $table->string('currency', 3);
            $table->string('payment_method')->nullable();

            // Legkisebb pénznemegységben (mint a payments DynamoDB táblánál is).
            // Előjeles: a sztornó (credit_note típusú) sorok negatív összeget tárolnak.
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('tax')->default(0);
            $table->bigInteger('total')->default(0);
            // A provider (Billingo) által a kiállított számlán ténylegesen
            // szereplő bruttó végösszeg, legkisebb pénznemegységben - az
            // egyeztetés ezt veti össze a total-lal (= a Stripe-on beszedett
            // összeg), lásd InvoiceReconciliationService::amountMismatches().
            $table->bigInteger('provider_total')->nullable();

            // Kapcsolódás a meglévő Stripe/Cashier fizetési flow-hoz (payment reference).
            $table->string('stripe_payment_intent_id')->nullable()->index();
            $table->string('stripe_subscription_id')->nullable()->index();
            // A fizetés időpontja (Stripe) - a számla teljesítési dátuma ehhez
            // igazodik, nem a (késve is történhető) kiállításhoz. Null: nem
            // Stripe-fizetésről szóló számla (lásd InvoiceService::buildCreateInvoiceData()).
            $table->timestamp('paid_at')->nullable();

            // A vevő helyének bizonyítékai (EU-s elektronikus szolgáltatás:
            // a teljesítés helye a vevő országa, ezt alá kell támasztani,
            // lásd /admin/docs/invoicing). tax_country: a számlázási cím
            // országa, amiből az áfakulcs készült (pillanatkép - a cím
            // később változhat); card_country: a kártyát kibocsátó bank
            // országa (Stripe, lásd RecordInvoiceCardCountryJob); ip_country:
            // a vásárláskori kérés országa (előfizetés megújításánál az
            // indító checkouté). Az eltérést a napi egyeztetés jelzi (lásd
            // InvoiceReconciliationService::locationEvidenceMismatches()),
            // location_evidence_reviewed_at: az admin átnézte.
            $table->string('tax_country', 2)->nullable();
            $table->string('card_country', 2)->nullable();
            $table->string('ip_country', 2)->nullable();
            $table->timestamp('location_evidence_reviewed_at')->nullable();

            $table->timestamp('issued_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('failure_reason')->nullable();
            // Sikertelen sztornó / kiküldés nyoma - lásd
            // App\Services\InvoiceReconciliationService.
            $table->timestamp('cancellation_failed_at')->nullable();
            $table->text('cancellation_failure_reason')->nullable();
            $table->timestamp('send_failed_at')->nullable();
            $table->text('send_failure_reason')->nullable();

            $table->timestamps();

            $table->index(['billing_account_id', 'status']);
            // Az egyeztetés (InvoiceReconciliationService) és az összesítők
            // (InvoiceSummaryService, admin dashboard) lekérdezéseihez.
            $table->index(['type', 'status', 'created_at']);
            $table->index(['type', 'issued_at']);
            // A napi egyeztetés failedCancellations()/failedSends() "IS NOT
            // NULL" lekérdezései index nélkül a teljes táblát olvasnák - a
            // mezők szinte mindig NULL-ok, így az index pici.
            $table->index('cancellation_failed_at');
            $table->index('send_failed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
