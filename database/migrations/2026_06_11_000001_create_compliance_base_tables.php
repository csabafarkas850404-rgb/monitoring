<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection()
    {
        return config('legal-compliance.connection', 'mysql');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('legal_regions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique(); // pl: EU, NA, LATAM
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('legal_countries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_region_id')->constrained('legal_regions')->onDelete('cascade');
            $table->string('name');
            $table->string('code', 2)->unique(); // ISO 3166-1 alpha-2 (pl: HU, DE, US)
            $table->string('default_locale', 5)->default('en');
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('legal_documents', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // privacy_policy, marketing_consent, terms
            $table->foreignId('legal_region_id')->nullable()->constrained('legal_regions')->onDelete(
                'cascade'
            ); // Csak terms esetén kötelező
            $table->integer('version')->default(1);
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->unique(['type', 'legal_region_id', 'version'], 'doc_type_region_version_unique');
        });

        Schema::connection($this->getConnection())->create('legal_document_countries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_document_id')->constrained('legal_documents')->onDelete('cascade');
            $table->foreignId('legal_country_id')->constrained('legal_countries');
            $table->string('title');
            $table->longText('content');
            $table->string('url')->nullable();
            $table->timestamps();

            $table->unique(['legal_document_id', 'legal_country_id'], 'legal_document_countries_id_unique');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('legal_document_countries');
        Schema::connection($this->getConnection())->dropIfExists('legal_documents');
        Schema::connection($this->getConnection())->dropIfExists('legal_countries');
        Schema::connection($this->getConnection())->dropIfExists('legal_regions');
    }
};
