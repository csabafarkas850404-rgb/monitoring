<?php

namespace App\Domain\Monitoring\Models;

use App\Domain\Monitoring\Policies\ReportSharePolicy;
use App\Models\User;
use Database\Factories\Monitoring\ReportShareFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Csak olvasható riport-link: a token hash-e (a nyers token csak a létrehozáskor látszik), opcionálisan
 * egy ügyfélcsoportra szűkítve.
 */
#[Guarded([])]
#[UseFactory(ReportShareFactory::class)]
#[UsePolicy(ReportSharePolicy::class)]
class ReportShare extends Model
{
    /** @use HasFactory<ReportShareFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['last_used_at' => 'immutable_datetime'];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Új megosztás: a nyers tokent adja vissza a modell mellett (csak itt érhető el).
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(User $user, ?MonitorGroup $group, ?string $label = null): array
    {
        $token = Str::random(40);
        $share = new self(['token_hash' => self::hashToken($token), 'label' => $label]);
        $share->user_id = $user->id;
        $share->monitor_group_id = $group?->id;
        $share->save();

        return [$share, $token];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MonitorGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(MonitorGroup::class, 'monitor_group_id');
    }
}
