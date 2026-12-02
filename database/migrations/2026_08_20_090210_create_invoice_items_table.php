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
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('quantity', 10, 2);
            $table->string('unit');
            // Legkisebb pénznemegységben, előjeles: a (rész)sztornó sorok
            // negatív összeget tárolnak.
            $table->bigInteger('unit_price');
            $table->string('unit_price_type'); // net|gross
            $table->string('vat_rate'); // pl. "27%", "AAM"
            $table->bigInteger('net_amount')->nullable();
            $table->bigInteger('gross_amount')->nullable();
            $table->string('comment')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
    }
};
