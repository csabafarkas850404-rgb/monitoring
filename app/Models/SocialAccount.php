<?php

namespace App\Models;

use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'provider', 'provider_user_id', 'avatar', 'refresh_token', 'refresh_token_client_id'])]
class SocialAccount extends Model
{
    use HasQueuedAudits;

    /**
     * A refresh token (Apple) sosem kerülhet ki szerializálással (JSON,
     * export), és az audit napló sem tartalmazhatja.
     *
     * @var list<string>
     */
    protected $hidden = ['refresh_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['refresh_token' => 'encrypted'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
