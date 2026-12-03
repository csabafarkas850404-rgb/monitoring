<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A rögzített hibák (App\Models\ReportedError): egy sor / hibaaláírás
 * (kivétel osztály + az első saját, app/ alatti kódsor, lásd App\Support\
 * ErrorReporting\ExceptionOrigin), az ismétlődés nem hoz létre újat, csak az
 * occurrences/last_seen_at értéket frissíti - lásd App\Repositories\
 * EloquentErrorRepository::findOrCreate().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reported_errors', function (Blueprint $table) {
            $table->id();
            $table->string('signature')->unique();
            $table->string('source')->default(config('app.slug'));
            $table->string('route_name')->nullable();
            $table->string('trace_id')->nullable();
            $table->text('exception_class');
            // Mentés előtt levágva és UTF-8-ra tisztítva (lásd App\Support\ErrorReporting\TextSanitizer).
            $table->text('message');
            $table->string('file');
            $table->integer('line');
            // A hívási lánc (fájl:sor függvény), argumentumok nélkül.
            $table->text('stack_trace')->nullable();
            $table->string('status')->default('OPEN');
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('last_seen_at')->useCurrent();
            // A legutóbbi újranyitás (lezárt hiba újra előfordult) - az összefoglaló levél ebből ismeri fel a visszatérő hibát.
            $table->timestamp('reopened_at')->nullable();
            $table->timestamp('claude_dispatched_at')->nullable();
            // A sikertelen auto-fix küldések száma (siker vagy újranyitás nullázza), lásd ErrorDispatchService.
            $table->unsignedSmallInteger('dispatch_attempts')->default(0);
            $table->timestamps();

            $table->index('status');
            $table->index('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reported_errors');
    }
};
