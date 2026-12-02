<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Napi statisztika-pillanatkép - lásd App\Services\DailyStatsService és
 * App\Console\Commands\CollectDailyStatsCommand. Egy sor = egy nap, a
 * `date` unique kulcson keresztül idempotensen (updateOrCreate)
 * felülírható, ha egy napot újra kell számolni.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->unsignedInteger('new_registrations')->default(0);
            $table->unsignedInteger('login_count')->default(0);
            $table->unsignedInteger('unique_login_users')->default(0);
            $table->unsignedInteger('matches_count')->default(0);
            $table->unsignedInteger('account_deletions')->default(0);
            $table->json('payments_by_currency')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_stats');
    }
};
