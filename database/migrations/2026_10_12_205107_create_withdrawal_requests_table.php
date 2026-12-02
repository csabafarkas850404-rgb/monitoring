<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A felhasználó által az Előfizetés oldalon beadott elállási nyilatkozatok
     * (lásd App\Services\WithdrawalRequestService). A nyilatkozat beadása maga az
     * elállás: az előfizetés azonnal megszűnik; az admin a Visszatérítések oldalon
     * számolja és utalja a visszatérítést, majd lezárja a kérelmet.
     */
    public function up(): void
    {
        Schema::create('withdrawal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('stripe_subscription_id')->nullable();
            // A csomag megnevezése a nyilatkozat pillanatában (a későbbi csomagváltástól független).
            $table->string('plan_label', 64);
            // A szerződés (előfizetés) megkötése és a nyilatkozat időpontja - az elállási határidő alapja.
            $table->timestamp('contract_started_at');
            $table->timestamp('requested_at');
            // Az előfizetés elszámolási időszaka a nyilatkozat pillanatában - az arányos összeghez
            // kell, mert az azonnali lemondás után már nem kérdezhető le (null, ha nem volt elérhető).
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            // App\Enums\WithdrawalRequestStatus
            $table->string('status', 16)->default('pending');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['status', 'requested_at']);
            // Előfizetésenként egy nyilatkozat: az egyidejű dupla beküldés második
            // INSERT-je itt bukik el (lásd WithdrawalRequestService::submit()).
            $table->unique(['user_id', 'stripe_subscription_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawal_requests');
    }
};
