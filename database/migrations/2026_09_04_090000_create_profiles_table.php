<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user profilja (weboldal, cégméret, beosztás, felhasználási cél, időzóna, avatar) - lásd a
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
            $table->string('website')->nullable();
            // A CompanySize enum értékei.
            $table->string('company_size', 16)->nullable();
            $table->string('job_title', 100)->nullable();
            // A ProfileUseCase enum értékei.
            $table->string('use_case', 32)->nullable();
            // IANA időzóna-azonosító; null esetén a config('monitoring.timezone') érvényes.
            $table->string('timezone', 64)->nullable();
            $table->string('avatar_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
