<?php

namespace App\Domain\Monitoring\Models;

use App\Models\User;
use Database\Factories\Monitoring\SignupAttributionFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy regisztráló első érintése: honnan jött (forrás, médium, kampány). A rögzítést a
 * CaptureAttribution middleware végzi a sessionbe, a RecordSignupAttribution listener menti el.
 */
#[Guarded([])]
#[UseFactory(SignupAttributionFactory::class)]
class SignupAttribution extends Model
{
    /** @use HasFactory<SignupAttributionFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
