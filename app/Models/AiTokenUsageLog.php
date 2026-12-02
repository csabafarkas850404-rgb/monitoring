<?php

namespace App\Models;

use App\Enums\AiUsageFeature;
use Illuminate\Database\Eloquent\Model;

/**
 * Egy sor App\Services\ClaudeClient egy sikeres hívásához - lásd a
 * migráció (database/migrations/*_create_ai_token_usage_logs_table.php)
 * docblockját. Nincs `updated_at` (csak `created_at` - a sor soha nem
 * módosul), ezért $timestamps helyett kézzel állítjuk be a $casts-ban.
 */
class AiTokenUsageLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'feature',
        'model',
        'input_tokens',
        'output_tokens',
        'total_tokens',
    ];

    protected function casts(): array
    {
        return [
            'feature' => AiUsageFeature::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'total_tokens' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
