<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Egy meghívás: ki hívta meg kit. A meghívott csak egyszer számíthat (egyedi), a jutalom (az első
        // kifizetett számla összege) az első sikeres fizetéskor kerül rögzítésre, és ha engedélyezett, a
        // meghívó Stripe-egyenlegére is jóváíródik (credit_applied_at).
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->timestamp('rewarded_at')->nullable();
            $table->unsignedInteger('reward_amount')->nullable();
            $table->string('reward_currency', 3)->nullable();
            $table->timestamp('credit_applied_at')->nullable();
            // Visszaélés-védelem: a meghívott regisztrációjának IP-je és böngészője (HMAC-hash), és ha gyanús
            // (same_ip, same_device, ip_cluster, device_cluster, cap), a jutalom visszatartva a felülvizsgálatig
            // (referrals:review). A visszatartott meghívás fizetéskor is rögzíti az összeget (reward_amount),
            // de rewarded_at csak jóváhagyáskor kerül be.
            $table->char('referred_ip_hash', 64)->nullable()->index();
            $table->char('referred_device_hash', 64)->nullable()->index();
            $table->string('flagged_reason', 32)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            // Visszatérítés: ha a meghívott teljes visszatérítést kap a jutalom után (lásd ReferralService::reverse()),
            // a jutalom érvényét veszti (reversed_at); a már jóváírt Stripe-egyenleg levonása a credit_reversed_at-ban.
            $table->timestamp('reversed_at')->nullable();
            $table->timestamp('credit_reversed_at')->nullable();
            $table->timestamps();

            $table->index(['referrer_id', 'rewarded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
    }
};
