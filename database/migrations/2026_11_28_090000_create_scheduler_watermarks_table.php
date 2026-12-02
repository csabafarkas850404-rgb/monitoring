<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Az ütemezett összefoglaló parancsok (error-reporter:send-summary,
 * error-reporter:send-sub-summary) "eddig feldolgoztam" jelzője - lásd
 * App\Support\ErrorReporting\SummaryWindow. Egy sor = egy ablak neve és a
 * legutóbb sikeresen lezárt ablak vége, így egy kimaradt futás (deploy,
 * átfedés, primary-régióváltás) sorai a következő összefoglalóba kerülnek.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduler_watermarks', function (Blueprint $table) {
            $table->string('name', 100)->primary();
            $table->dateTime('watermark');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduler_watermarks');
    }
};
