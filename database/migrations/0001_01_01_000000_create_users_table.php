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
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            // Email-csere megerősítésig (lásd AccountController).
            $table->string('pending_email')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            // App\Enums\Role - lásd App\Http\Middleware\EnsureUserIsAdmin.
            $table->unsignedTinyInteger('role')->default(0);
            // Közösségi bejelentkezéssel regisztrált usernek nincs jelszava.
            $table->string('password')->nullable();
            $table->rememberToken();
            // Az ennél korábban belépett webes sessionök érvénytelenek (lásd
            // App\Http\Middleware\EnsureSessionIsCurrent,
            // App\Services\UnverifiedAccountClaimService).
            $table->timestamp('sessions_invalidated_at')->nullable();
            // Lásd App\Services\MfaService.
            $table->text('mfa_totp_secret')->nullable();
            $table->timestamp('mfa_totp_confirmed_at')->nullable();
            // SMS-es belépés (lásd App\Services\PhoneCodeService): a szám
            // titkosítva (encrypted cast), a kereséshez és az egyediséghez a
            // HMAC hash-e (lásd App\Support\PhoneNumber::hash()).
            $table->text('phone')->nullable();
            $table->string('phone_hash', 64)->nullable()->unique();
            $table->timestamp('phone_verified_at')->nullable();
            // legal-compliance: jogi/compliance régió és ország, lásd
            // App\Http\Middleware\EnsureLegalCompliance.
            $table->string('default_region_code', 5)->nullable();
            $table->string('default_country_code', 5)->nullable();
            $table->string('temp_region_code', 5)->nullable();
            // Struktúra: {"privacy_policy": 1, "marketing_consent": 2, "terms": 1}
            $table->json('accepted_compliance')->nullable();
            $table->string('locale', 2)->default(config('app.locale'));
            // Kérhet-e havi riport e-mailt (lásd SendMonthlyReportsCommand); a profil oldalon kapcsolható.
            $table->boolean('monthly_report_enabled')->default(true);
            $table->timestamps();
            // Laravel Cashier (Billable) ügyfél-oszlopok.
            $table->string('stripe_id')->nullable()->index();
            $table->string('pm_type')->nullable();
            $table->string('pm_last_four', 4)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->softDeletes();
            // Moderáció (App\Services\UserSafetyService) - a
            // suspended_by_report_id idegen kulcsát a user_reports migrációja
            // adja hozzá (a user_reports tábla a users-re hivatkozik, ezért
            // csak utána jöhet létre).
            $table->timestamp('restricted_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspension_reason')->nullable();
            $table->unsignedBigInteger('suspended_by_report_id')->nullable();
            // A napi statisztika (App\Services\DailyStatsService) regisztráció-
            // és fiók-törlés számlálásához.
            $table->index('created_at');
            $table->index('deleted_at');
            // A korlátozott, nem felfüggesztett userek listája (a "Jel-egyezések" fül:
            // AbuseSignalService::usersAwaitingSignalReview(), restricted_at szerint rendezve).
            $table->index(['restricted_at', 'suspended_at']);
            // A határidőnél régebben felfüggesztettek napi keresése
            // (SuspensionBillingService::cancelLongSuspended()).
            $table->index('suspended_at');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
