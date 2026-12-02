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
        Schema::create('user_blocks', function (Blueprint $table) {
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            // Összetett elsődleges kulcs: egy user egy másikat egyszer tilthat le (nincs külön id).
            // A blocker_id-re vonatkozó lekérdezéseket (és az idegen kulcsot) a kulcs bal oldali
            // előtagja szolgálja ki.
            $table->primary(['blocker_id', 'blocked_id']);
            // A "ki tiltott le engem" irányhoz (UserSafetyService::blockedUserIds()).
            $table->index('blocked_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_blocks');
    }
};
