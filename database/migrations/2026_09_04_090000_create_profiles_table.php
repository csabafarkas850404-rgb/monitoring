<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user profilja (nem, keresett nem, születési dátum, avatar) - lásd a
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
            $table->string('gender')->nullable();
            // App\Enums\LookingFor - lásd DiscoverController::list().
            $table->string('looking_for')->nullable();
            // A Felfedezés szűrőjének többi mezője (lásd App\Models\Profile::
            // discoverFilter()): NULL = nincs korlát. A szűrő a profil-cache-sel
            // (Profile::cachedByUserId()) együtt jön, külön olvasás nélkül.
            $table->unsignedTinyInteger('discover_age_min')->nullable();
            $table->unsignedTinyInteger('discover_age_max')->nullable();
            $table->unsignedSmallInteger('discover_distance_min_km')->nullable();
            $table->unsignedSmallInteger('discover_distance_max_km')->nullable();
            $table->date('birthdate')->nullable();
            $table->string('avatar_path')->nullable();
            // App\Enums\IllustratedAvatar - az avatar_path-szal kölcsönösen kizárják egymást.
            $table->string('illustrated_avatar_key')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
