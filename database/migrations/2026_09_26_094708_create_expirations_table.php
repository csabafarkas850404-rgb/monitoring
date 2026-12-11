<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expirations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category', 32);
            $table->date('expires_on')->index();
            $table->text('notes')->nullable();
            // Automatikusan (App\Services\ExpirationService) frissített
            // tételnél egyedi azonosító (pl. "tls:monitoring.example.com"), kézi
            // tételnél null.
            $table->string('auto_key')->nullable()->unique();
            // Mely "lejárat előtt N nappal" emlékeztetők mentek már ki
            // (lásd config/expirations.php 'notify_days_before').
            $table->json('notified_days_before')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expirations');
    }
};
