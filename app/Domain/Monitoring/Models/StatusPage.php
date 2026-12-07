<?php

namespace App\Domain\Monitoring\Models;

use App\Domain\Monitoring\Policies\StatusPagePolicy;
use App\Models\User;
use Database\Factories\Monitoring\StatusPageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Publikus (vagy jelszóval védett) státuszoldal, amely a kiválasztott
 * monitorok állapotát mutatja a végfelhasználóknak.
 *
 * A custom_domain és a márkajelzés (logo_path, brand_color, hide_branding)
 * csomagfüggő, ezért a user_id-val együtt nem tömegesen kitölthető. A
 * password_hash cast-ja "hashed": a nyers jelszót kell beállítani, a modell
 * hash-eli.
 */
#[Fillable(['slug', 'title', 'is_public', 'password_hash'])]
#[Hidden(['password_hash'])]
#[UseFactory(StatusPageFactory::class)]
#[UsePolicy(StatusPagePolicy::class)]
class StatusPage extends Model
{
    /** @use HasFactory<StatusPageFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'password_hash' => 'hashed',
            'hide_branding' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<Monitor, $this, StatusPageMonitor, 'pivot'>
     */
    public function monitors(): BelongsToMany
    {
        return $this->belongsToMany(Monitor::class, 'status_page_monitor')
            ->using(StatusPageMonitor::class)
            ->withPivot(['sort_order', 'display_name'])
            ->orderByPivot('sort_order');
    }

    public function isPasswordProtected(): bool
    {
        return $this->password_hash !== null;
    }
}
