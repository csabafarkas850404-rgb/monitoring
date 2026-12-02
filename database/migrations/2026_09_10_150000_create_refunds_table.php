<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit-napló minden ténylegesen elindított visszatérítésről (önkéntes
 * és admin-diszkrecionális egyaránt) - lásd /admin/docs/refund-policy
 * 6. és 5.2. szakasz. A mezőlista a jogi kutatás
 * (subscription_refund_consumer_law_EU_US_2026.md) 10. szakaszában
 * javasolt minimális sémát követi, a projekt már meglévő oszlop-
 * elnevezési konvencióihoz igazítva (lásd 2026_08_20_090209_create_invoices_table.php).
 *
 * Szándékosan KÜLÖN tábla a payments DynamoDB naplótól
 * (App\Services\PaymentRecordService) - ez utóbbi szabad-formátumú
 * eseménynapló, ez itt viszont egy strukturált, `rule_code`-dal
 * kategorizált, SQL-esen riportolható/szűrhető rekord (pl. "mennyi ment
 * ki jogszabályi kötelezettség címén" lekérdezéshez).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();

            $table->string('stripe_subscription_id')->nullable()->index();
            $table->string('stripe_payment_intent_id')->nullable()->index();
            $table->string('provider')->default('stripe');
            // Unique: ugyanaz a Stripe-visszatérítés nem rögzíthető kétszer (lásd
            // AdminRefundController::store(), dupla beküldés).
            $table->string('provider_refund_id')->nullable()->unique();

            $table->string('jurisdiction_country', 2)->nullable();
            $table->string('jurisdiction_region', 5)->nullable();

            $table->string('reason'); // App\Enums\RefundReason
            $table->string('rule_code'); // App\Enums\RefundRuleCode

            // Legkisebb pénznemegységben, mint az invoices.total.
            $table->bigInteger('amount');
            $table->string('currency', 3);

            $table->string('status')->default('processed');
            $table->timestamp('requested_at');
            $table->timestamp('processed_at')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'rule_code']);
            // Az egyeztetés státusz szerinti listái: InvoiceReconciliationService::failedRefunds()
            // (status = failed) és undocumentedRefunds() (status = processed, created_at szerinti
            // határral és rendezéssel).
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
