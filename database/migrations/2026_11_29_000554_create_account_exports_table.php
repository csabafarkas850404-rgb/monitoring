<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A GDPR adatexport (15., 20. cikk) állapota: userenként egyetlen sor, amit
 * egy új kérés újrahasznosít (App\Services\AccountExportRequestService). A
 * fájlt a GenerateAccountExportJob írja a régió s3_exports diszkjére
 * (`account-exports/{user_id}/...`), a sor mondja meg, hol van és meddig él.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_exports', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            // AccountExportStatus: pending, processing, ready, failed.
            $table->string('status', 16);
            // Az APP_REGION, amelyik a fájlt írta (a prune parancs csak a saját régió sorait törli);
            // single-region telepítésnél null.
            $table->string('region_code', 16)->nullable();
            $table->string('path', 255)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->dateTime('requested_at');
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();

            // A prune parancs keresése: lejárt sorok.
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_exports');
    }
};
