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
            $table->timestamps();

            $table->index(['referrer_id', 'rewarded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
    }
};
