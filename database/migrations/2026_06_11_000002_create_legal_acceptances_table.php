<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A jogi dokumentumok elfogadási naplója (LEGAL_COMPLIANCE_ACCEPTANCE_DRIVER=
 * eloquent esetén, lásd App\Repositories\EloquentLegalAcceptanceRepository).
 * A userhez tartozó compliance-oszlopok (default_region_code stb.) a users
 * tábla migrációjában vannak.
 */
return new class extends Migration
{
    public function getConnection()
    {
        return config('legal-compliance.connection', 'mysql');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('legal_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('legal_document_id')->constrained('legal_documents')->onDelete('cascade');
            $table->string('type');
            $table->integer('version');
            // Régió nélküli dokumentumnál (pl. privacy_policy) üres.
            $table->string('region_code', 2)->nullable();
            // default_country_code nélküli usernél üres.
            $table->string('country_code', 2)->nullable();
            $table->string('locale', 5);
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
            // A user egy adott type+region kombinációjú legutóbbi elfogadásának
            // lookupjához (EloquentLegalAcceptanceRepository::getAcceptanceForUser()).
            $table->index(['user_id', 'type', 'region_code']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('legal_acceptances');
    }
};
