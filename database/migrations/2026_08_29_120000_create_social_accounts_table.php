<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('provider_user_id');
            $table->string('avatar')->nullable();
            // Az Apple refresh tokenje (titkosítva, lásd SocialAccount): a fiók
            // törlésekor vissza kell vonni (Apple-irányelv). A
            // refresh_token_client_id az az OAuth kliens (iOS Bundle ID vagy a
            // webes Services ID), amelynek a tokent kiadták - visszavonni csak
            // ugyanezzel lehet.
            $table->text('refresh_token')->nullable();
            $table->string('refresh_token_client_id')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
