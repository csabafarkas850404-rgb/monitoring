<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Az ajánlóprogram meghívó-kódja: felhasználónként egy (az első megnyitáskor jön létre).
        Schema::create('referral_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code', 12)->unique();
            // A kód tulajdonosának utoljára látott IP-je és böngészője (HMAC-hash, nyers érték nem tárolódik):
            // ezzel egyezik-e a meghívott regisztrációja, lásd ReferralService::attribute().
            $table->char('owner_ip_hash', 64)->nullable();
            $table->char('owner_device_hash', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_codes');
    }
};
