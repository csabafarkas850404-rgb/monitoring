<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Visszaélés elleni jelek HMAC-hash-ei (lásd App\Services\AbuseBlocklistService):
     * a nyers e-mail-cím, kártya-ujjlenyomat és telefonszám SOSEM kerül ide.
     *
     * - abuse_blocklist_entries: a tiltott / vásárlással rendelkező, törölt fiókok
     *   jelei. expires_at null = a tiltás feloldásáig él.
     * - user_abuse_signals: melyik (élő) fiókhoz tartozik melyik kártya/eszköz
     *   jel - ebből tudjuk a felfüggesztéskor/törléskor, mit kell a
     *   blocklistre másolni. A fiók törlésekor a sorai törlődnek.
     */
    public function up(): void
    {
        Schema::create('abuse_blocklist_entries', function (Blueprint $table) {
            $table->id();
            // App\Enums\AbuseSignalKind
            $table->string('kind', 16);
            $table->string('value_hash', 64);
            // App\Enums\AbuseBlocklistReason
            $table->string('reason', 32);
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['kind', 'value_hash']);
        });

        Schema::create('user_abuse_signals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // App\Enums\AbuseSignalKind (card/phone - az e-mail a users táblában van)
            $table->string('kind', 16);
            $table->string('value_hash', 64);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            // Az admin hamis találatnak minősítette: nem korlátoz újra miatta.
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'kind', 'value_hash']);
            $table->index(['kind', 'value_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_abuse_signals');
        Schema::dropIfExists('abuse_blocklist_entries');
    }
};
