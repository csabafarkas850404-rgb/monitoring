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
        Schema::create('user_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reported_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason');
            $table->text('description')->nullable();
            $table->string('status')->default('pending');
            // Admin-felülvizsgálat (AdminReportController).
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution_note')->nullable();
            // A bejelentéskori beszélgetés-pillanatkép (ModerationEvidenceService).
            $table->json('evidence_snapshot')->nullable();
            // AI-triázs (App\Jobs\TriageUserReportJob).
            $table->string('ai_priority')->nullable();
            $table->text('ai_summary')->nullable();
            $table->timestamps();

            // A (reported_user_id, status) a csak reported_user_id-re szűrő
            // lekérdezéseket (és a reported_user_id idegen kulcsot) is lefedi.
            $table->index(['reported_user_id', 'status']);
            $table->index('status');
            // Az admin dashboard bejelentés-grafikonjához.
            $table->index('created_at');
        });

        // A users.suspended_by_report_id idegen kulcsa itt, mert a két tábla
        // kölcsönösen hivatkozik egymásra (lásd a users migrációját).
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('suspended_by_report_id')->references('id')->on('user_reports')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['suspended_by_report_id']);
        });

        Schema::dropIfExists('user_reports');
    }
};
