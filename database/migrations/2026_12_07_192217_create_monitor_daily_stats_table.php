<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Napi aggregátum a nyers mérésekből: az uptime-történet ebből
        // számolódik, nem a monitor_check_results táblából.
        Schema::create('monitor_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('checks')->default(0);
            $table->unsignedInteger('failures')->default(0);
            $table->decimal('uptime_percent', 5, 2)->default(100);
            $table->unsignedInteger('avg_response_ms')->nullable();
            $table->unsignedInteger('p95_response_ms')->nullable();

            $table->unique(['monitor_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_daily_stats');
    }
};
