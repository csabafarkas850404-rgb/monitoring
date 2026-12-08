<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Ügyfél/csoport (lásd monitor_groups), a csoport törlésekor a monitor megmarad.
            $table->foreignId('monitor_group_id')->nullable()->constrained('monitor_groups')->nullOnDelete();
            $table->string('name');
            // App\Domain\Monitoring\Enums\MonitorType
            $table->string('type', 16);
            // HTTP és kulcsszó típusnál az URL, TCP port típusnál a host + port.
            $table->string('url', 2048)->nullable();
            $table->string('host')->nullable();
            $table->unsignedSmallInteger('port')->nullable();
            $table->string('method', 8)->default('GET');
            // Az elfogadott HTTP státuszkód-tartomány (alapból 200-399).
            $table->unsignedSmallInteger('expected_status_min')->default(200);
            $table->unsignedSmallInteger('expected_status_max')->default(399);
            $table->string('keyword')->nullable();
            $table->unsignedSmallInteger('check_interval_seconds')->default(300);
            $table->unsignedTinyInteger('timeout_seconds')->default(10);
            $table->boolean('is_paused')->default(false);
            // A csomag korlátja miatt (lásd monitors:enforce-plan-limits) szüneteltetett: csomagváltáskor
            // visszakapcsol, a felhasználó saját szüneteltetésétől eltérően.
            $table->boolean('paused_by_plan')->default(false);
            // App\Domain\Monitoring\Enums\MonitorStatus
            $table->string('status', 16)->default('pending');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->unsignedTinyInteger('health_score')->nullable();
            $table->timestamp('ssl_expires_at')->nullable();
            $table->timestamp('domain_expires_at')->nullable();
            // Mely "lejárat előtt N nappal" értesítések mentek már ki (lásd
            // config('monitoring.expiry_notify_days_before')); a lejárati dátum
            // változásakor (megújítás) újraindulnak.
            $table->json('ssl_notified_days')->nullable();
            $table->json('domain_notified_days')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
            // A monitors:dispatch-due parancs lekérdezéséhez.
            $table->index(['is_paused', 'next_check_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitors');
    }
};
