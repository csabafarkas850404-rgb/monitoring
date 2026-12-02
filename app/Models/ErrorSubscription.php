<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErrorSubscription extends Model
{
    protected $fillable = ['reported_error_id', 'user_id', 'email', 'locale', 'resolution_message', 'notified_at'];

    protected $casts = ['notified_at' => 'datetime'];

    /**
     * A címet MINDIG kisbetűsen tároljuk (bármelyik írási úton): az egyedi
     * (reported_error_id, email) kulcs és az `email = ?` keresések (adatexport,
     * fióktörlés) erre épülnek, nincs szükség LOWER(email)-re - ami nem tudna indexet használni.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => mb_strtolower($value));
    }

    /**
     * @return BelongsTo<ReportedError, $this>
     */
    public function reportedError(): BelongsTo
    {
        return $this->belongsTo(ReportedError::class, 'reported_error_id');
    }
}
