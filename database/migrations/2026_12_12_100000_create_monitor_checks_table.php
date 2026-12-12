<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Egyedi ellenőrzések (lásd App\Models\MonitorCheck): a felhasználó saját, a weboldalán megvalósított
 * állapot-végpontjai (pl. adatbázis, Redis, sor), amelyeket a monitor ciklusa hív meg.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitor_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            // A monitor URL-jének origin-jéhez fűzött útvonal (mindig "/"-rel kezdődik), pl. /health/db.
            $table->string('path', 1024);
            // A kéréssel küldött titok (X-Monitoring-Token), titkosítva tárolva (encrypted cast).
            $table->text('token');
            // Az elfogadott HTTP státuszkód-tartomány (alapból 200-299).
            $table->unsignedSmallInteger('expected_status_min')->default(200);
            $table->unsignedSmallInteger('expected_status_max')->default(299);
            // Ha meg van adva, a válasz törzsének tartalmaznia kell (kis-nagybetű érzéketlenül).
            $table->string('keyword')->nullable();
            $table->unsignedTinyInteger('timeout_seconds')->default(10);
            // App\Enums\MonitorStatus (a monitoréval azonos flapping-védelemmel).
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            // Az aktuális hibasorozat első hibás ellenőrzésének ideje (siker után null).
            $table->timestamp('failing_since')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->unsignedSmallInteger('last_status_code')->nullable();
            $table->unsignedInteger('last_response_time_ms')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();

            $table->unique(['monitor_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_checks');
    }
};
