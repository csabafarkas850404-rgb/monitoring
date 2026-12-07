<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitor_audit_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_audit_id')->constrained()->cascadeOnDelete();
            // App\Domain\Monitoring\Enums\AuditIssueCategory
            $table->string('category', 16);
            // App\Domain\Monitoring\Enums\AuditIssueSeverity
            $table->string('severity', 16);
            // Stabil problémakód (pl. "missing_meta_description"), ebből lesz a fordított szöveg.
            $table->string('code', 64);
            $table->json('message_params')->nullable();
            // Az érintett oldal URL-je.
            $table->string('url', 2048)->nullable();

            $table->index(['monitor_audit_id', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_audit_issues');
    }
};
