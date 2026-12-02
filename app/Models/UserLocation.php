<?php

namespace App\Models;

use App\Models\Concerns\UsesTestScopedTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A user utolsó ismert GPS-koordinátája, a régiónkénti Postgres+PostGIS
 * "locations" kapcsolaton (config/database.php) - lásd
 * App\Services\UserLocationService. Nincs `user()` BelongsTo reláció: a
 * `users` tábla egy MÁSIK adatbázis-motoron (MySQL) van, Eloquent nem tud
 * cross-connection relációt feloldani egyetlen lekérdezéssel.
 *
 * Elsődleges kulcs a `user_id` (nem auto-increment id) - egy userhez
 * legfeljebb egy sor tartozik, `updateOrCreate(['user_id' => ...], ...)`
 * mintával írva, lásd UserLocationService::recordLocation().
 *
 * @property int $user_id
 * @property float $latitude
 * @property float $longitude
 * @property bool $is_manual
 * @property int|null $manual_city_id
 * @property Carbon|null $updated_at
 */
class UserLocation extends Model
{
    use UsesTestScopedTable;

    protected $connection = 'locations';

    protected $table = 'user_locations';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'user_id',
        'latitude',
        'longitude',
        'is_manual',
        'manual_city_id',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'is_manual' => 'boolean',
            'manual_city_id' => 'integer',
        ];
    }
}
