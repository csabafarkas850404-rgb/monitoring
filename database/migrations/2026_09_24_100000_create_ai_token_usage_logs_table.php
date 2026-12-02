<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Az App\Services\ClaudeClient minden sikeres hívásához egy sort ír ide
 * (lásd ClaudeClient::recordUsage()) - App\Enums\AiUsageFeature szerint
 * megkülönböztetve, hogy melyik AI-funkció (support chatbot, jelentés-
 * triázs, fellebbezés-válasz draft/fordítás, ticket-fordítás, ops digest)
 * mennyi tokent használt. Ez adja az admin "AI token használat" felület
 * (App\Http\Controllers\Admin\AdminAiUsageController) és a havi
 * token-keret riasztás (App\Console\Commands\CheckAiTokenUsageBudgetCommand)
 * alapját - lásd config/ai-usage.php a keret/riasztás beállításokról.
 *
 * Csak SIKERES hívásokat naplózunk (a ClaudeClient hibás válasz esetén nem
 * ad vissza usage adatot) - egy elhasalt hívás nem fogyaszt Anthropic-oldali
 * tokent, tehát nincs is mit naplózni hozzá.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_token_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->string('feature', 40);
            $table->string('model', 60);
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('output_tokens');
            // A gyakori "havi összesítés" lekérdezéshez (SUM) redundánsan
            // eltárolva, hogy ne kelljen minden aggregálásnál input+output
            // összeadás - lásd App\Services\AiTokenUsageService.
            $table->unsignedInteger('total_tokens');
            $table->timestamp('created_at');

            $table->index(['feature', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_token_usage_logs');
    }
};
