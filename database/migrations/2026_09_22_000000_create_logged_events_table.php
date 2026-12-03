<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A naplózott (Log::warning()+ és report()-olt kivétel) bejegyzések
 * (App\Models\LoggedEvent), lásd App\Support\ErrorReporting\DatabaseLogHandler.
 *
 * Az `origin` ('http'/'console') a legutóbbi előfordulás eredetét jelzi. A
 * `handler_reported` azt, hogy az exception handler a kivételt a reported_errors-ba
 * is rögzítette (queue job és artisan parancs kivételét is) - a vezérlőpult a
 * háttérfeladat-hibák számolásakor ezeket kihagyja, hogy ne számolja kétszer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('logged_events', function (Blueprint $table) {
            $table->id();
            $table->string('signature')->unique();
            $table->string('source')->default(config('app.slug'));
            $table->string('origin')->default('http');
            $table->string('channel')->nullable();
            $table->string('level');
            $table->text('message');
            $table->json('context')->nullable();
            $table->string('file')->nullable();
            $table->integer('line')->nullable();
            // A kivételt az exception handler a reported_errors-ba is rögzítette - a vezérlőpult/összefoglaló ezeket nem számolja kétszer.
            $table->boolean('handler_reported')->default(false);
            $table->unsignedInteger('occurrences')->default(1);
            $table->string('status')->default('OPEN');
            $table->timestamp('claude_dispatched_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->index(['level', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logged_events');
    }
};
