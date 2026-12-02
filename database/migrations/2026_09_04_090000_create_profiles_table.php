<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user profilja (születési dátum, avatar) - lásd a
 * App\Models\Profile docblockját. A sor csak az első mentéskor jön létre
 * (lásd App\Http\Middleware\EnsureProfileIsComplete).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            // 1:1 a userrel: a user_id az elsődleges kulcs (nincs külön id és unique index).
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->date('birthdate')->nullable();
            $table->string('avatar_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
