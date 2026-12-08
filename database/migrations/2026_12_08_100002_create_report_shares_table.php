<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Csak olvasható, bejelentkezés nélkül megnyitható riport-link az ügyfélnek (ügynökségi csomagok).
        // A tokent csak hash-elve tároljuk (a link a létrehozáskor jelenik meg egyszer); a csoport nélküli
        // megosztás a felhasználó összes monitorát mutatja. A csoport törlésekor a megosztás is megszűnik.
        Schema::create('report_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('monitor_group_id')->nullable()->constrained('monitor_groups')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('label', 100)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_shares');
    }
};
