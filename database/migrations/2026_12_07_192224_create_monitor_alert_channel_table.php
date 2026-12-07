<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitor_alert_channel', function (Blueprint $table) {
            $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alert_channel_id')->constrained()->cascadeOnDelete();

            $table->primary(['monitor_id', 'alert_channel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_alert_channel');
    }
};
