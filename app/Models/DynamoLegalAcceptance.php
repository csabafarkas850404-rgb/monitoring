<?php

namespace App\Models;

use App\Models\Concerns\UsesTestScopedDynamoTable;
use BaoPham\DynamoDb\DynamoDbModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Elfogadási log rekord DynamoDB-ben.
 *
 * Tábla kulcsstruktúra (a táblát a dynamodb:create-legal-acceptances-table parancs hozza létre):
 *   - Hash key:  user_id
 *   - Range key: id (ULID, időrendben rendezhető és egyedi)
 *
 * GSI nincs: egy adott user egy adott type+region kombinációjú legutóbbi elfogadását a
 * user_id hash key-en indexelt Query adja (legújabb elöl, szűrve type-ra és region_code-ra, lásd
 * App\Repositories\DynamoLegalAcceptanceRepository::getAcceptanceForUser()). A korábbi
 * "type_region_index" GSI (user_type_region = "{user_id}#{type}#{region_code}") minden írást
 * megduplázott, ezért megszűnt; a régi sorokon a user_type_region attribútum még ott lehet, de
 * senki nem olvassa, és már nem írjuk.
 *
 * @property mixed $id
 * @property mixed $legal_document_id
 * @property mixed $version
 */
class DynamoLegalAcceptance extends DynamoDbModel
{
    use UsesTestScopedDynamoTable;

    protected $primaryKey = 'user_id';

    protected $compositeKey = ['user_id', 'id'];

    protected $fillable = [
        'id',
        'user_id',
        'legal_document_id',
        'type',
        'version',
        'region_code',
        'country_code',
        'locale',
        'ip_address',
        'user_agent',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('legal-compliance.acceptance.dynamodb.table', 'legal_acceptances'));

        if ($connection = config('legal-compliance.acceptance.dynamodb.connection')) {
            $this->setConnection($connection);
        }
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model) {
            if (empty($model->id)) {
                $model->id = (string) Str::ulid();
            }
        });
    }

    /**
     * @return BelongsTo<LegalDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }
}
