<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitor_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->timestamp('ran_at');
            // Health score (0-100) az audit idején.
            $table->unsignedTinyInteger('score');
            // Kategóriánkénti összesítő (db / pont).
            $table->json('summary')->nullable();

            $table->index(['monitor_id', 'ran_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_audits');
    }
};
