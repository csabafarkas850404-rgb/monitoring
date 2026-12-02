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
        Schema::create('user_regions', function (Blueprint $table) {
            // 1:1 a userrel: a user_id az elsődleges kulcs (nincs külön id és unique index).
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('region_code', 10);
            $table->timestamp('switched_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_regions');
    }
};
