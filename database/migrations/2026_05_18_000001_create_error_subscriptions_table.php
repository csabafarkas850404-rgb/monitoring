<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feliratkozás egy rögzített hiba javításáról szóló értesítésre. A vendég
 * (nem bejelentkezett) userek is feliratkozhatnak e-mail cím megadásával
 * (lásd App\Http\Middleware\InterceptInternalErrors), nekik nincs user_id-juk,
 * ezért az nullable. A "saját feliratkozásaim" oldalak (error-reporter.
 * subscriptions.*) bejelentkezést igényelnek, azt a user_id nélküli sorok
 * nem érintik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reported_error_id')->constrained('reported_errors')->onDelete('cascade');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('email');
            $table->string('locale', 10)->default('en');
            $table->text('resolution_message')->nullable();
            // Mikor ment ki a javításról szóló levél - egy újranyitás és újabb lezárás nem küldi el újra.
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            // Egy cím egyszer iratkozhat fel ugyanarra a hibára (kisbetűs címmel mentve).
            $table->unique(['reported_error_id', 'email']);
            $table->index(['user_id', 'email']);
            // A fiók adatexportja és törlése a user_id-n KÍVÜL a megerősített címre is keres
            // (AccountExportService::errorSubscriptionsOf(), AccountDeletionService::
            // deleteErrorSubscriptions()): az `email = ?` ággal együtt index_merge-dzsel.
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_subscriptions');
    }
};
