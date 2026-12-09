<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Honnan jött a regisztráló (első érintés): az utm_* paraméterekből, ennek hiányában a Referer
        // gazdagépéből; a meghívó linkek (/r/kód) a "referral-program" forrást kapják, a közvetlen
        // belépés a "direct"-et. Felhasználónként egy sor (egyedi); a felhasználó törlésekor törlődik.
        // Személyes adatot nem tárol (se IP, se teljes Referer, csak a gazdagép).
        Schema::create('signup_attributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('source', 64);
            $table->string('medium', 64)->nullable();
            $table->string('campaign', 64)->nullable();
            $table->string('referrer_host', 190)->nullable();
            $table->string('landing_path', 190)->nullable();
            $table->timestamps();

            $table->index(['source', 'medium', 'campaign']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signup_attributions');
    }
};
