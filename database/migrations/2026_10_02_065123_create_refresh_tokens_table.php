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
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Egy bejelentkezés (eszköz) = egy sor, a rotáció ezt a sort írja
            // felül (lásd RefreshTokenService). Ez kerül az access token "sid"
            // claimjébe, és a refresh token elejére is (a token alapján ezzel
            // keressük meg a sort).
            $table->uuid('family_id')->unique();
            // Az aktuális token SHA-256 hash-e (hex) - magát a tokent nem
            // tároljuk.
            $table->char('token_hash', 64);
            // Az előző (elforgatott) token hash-e és a rotáció ideje: a grace
            // perioden belül az előző token még egyszer beváltható (lásd
            // config/auth.php refresh_grace_period_seconds).
            $table->char('previous_token_hash', 64)->nullable();
            $table->timestamp('rotated_at')->nullable();
            // Az aktuális token, az ELŐZŐ tokenből származtatott kulccsal
            // titkosítva: a grace perioden belüli újrapróbálás ugyanazt az
            // utódot kapja vissza (csak az tudja visszafejteni, akinél az
            // előző token van).
            $table->text('successor_ciphertext')->nullable();
            // Csúszó lejárat: minden rotáció kitolja. A napi model:prune ez
            // alapján törli a lejárt sorokat (RefreshToken::prunable()).
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('refresh_tokens');
    }
};
