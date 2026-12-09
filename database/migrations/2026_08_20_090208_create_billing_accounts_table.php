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
        Schema::create('billing_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            // Magánszemély vagy cég (App\Enums\BillingCustomerType). Cégnél a name a cégnév.
            $table->string('customer_type', 16)->default('individual');
            // Cégnél az adóazonosító normalizált alakja: magyar adószám (12345678-1-42), EU-s közösségi adószám
            // (DE123456789), amerikai EIN vagy ausztrál ABN. Magánszemélynél mindig null.
            $table->string('tax_number')->nullable();
            // Mikor erősítette meg a VIES az EU-s közösségi adószámot (fordított adózás csak ezzel jár).
            $table->timestamp('vat_verified_at')->nullable();
            $table->string('email')->nullable();
            $table->json('billing_address')->nullable();
            // Providerenkénti ismert külső ügyfél-referencia, pl. {"billingo": "42"} -
            // elkerülendő, hogy minden számlázáskor újra létrehozzuk az ügyfelet a providernél.
            $table->json('provider_customer_refs')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('billing_accounts');
    }
};
