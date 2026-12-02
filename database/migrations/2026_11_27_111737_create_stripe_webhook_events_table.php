<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A feldolgozott / épp feldolgozás alatt álló Stripe webhook események
     * (App\Models\StripeWebhookEvent). A megosztott MySQL-ben él, nem a
     * régiónkénti Redisben, hogy ugyanazt az eseményt két régió se dolgozza
     * fel kétszer.
     *
     * - event_id: a Stripe esemény azonosítója (evt_...), egyedi.
     * - locked_until: a feldolgozás zárja; egy menet közben leállt folyamat
     *   zárja ennél a pillanatnál lejár, és a Stripe újraküldése átveheti.
     * - lock_owner: a zárat tartó kézbesítés véletlen azonosítója - a hiba
     *   utáni elengedés csak a saját zárat törli, egy lejárt zárat közben
     *   átvevő másik kézbesítését nem.
     * - processed_at: a sikeres feldolgozás ideje - utána minden kézbesítés
     *   feldolgozás nélkül 200-at kap.
     */
    public function up(): void
    {
        Schema::create('stripe_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 255)->unique();
            $table->timestamp('locked_until')->nullable();
            $table->string('lock_owner', 40)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_webhook_events');
    }
};
