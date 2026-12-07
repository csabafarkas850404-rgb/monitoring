<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 64)->unique();
            $table->string('title', 120);
            $table->boolean('is_public')->default(true);
            // Jelszóvédett oldalnál a jelszó hash-e, egyébként null.
            $table->string('password_hash')->nullable();
            $table->string('custom_domain')->nullable()->unique();
            $table->string('logo_path')->nullable();
            $table->string('brand_color', 7)->nullable();
            $table->boolean('hide_branding')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_pages');
    }
};
