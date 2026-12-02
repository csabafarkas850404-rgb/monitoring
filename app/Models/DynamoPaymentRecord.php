<?php

namespace App\Models;

use App\Models\Concerns\HasOptionalDynamoAttributes;
use App\Models\Concerns\UsesTestScopedDynamoTable;
use App\Traits\HasQueuedAudits;
use Aws\DynamoDb\Exception\DynamoDbException;
use BaoPham\DynamoDb\DynamoDbModel;
use BaoPham\DynamoDb\Facades\DynamoDb;

/**
 * Egy fizetési esemény naplóbejegyzése DynamoDB-ben (egyszeri fizetés vagy előfizetéssel
 * kapcsolatos esemény). A tényleges előfizetés-állapotot maga a Cashier tartja karban
 * MySQL-ben (subscriptions tábla) - ez a tábla az alkalmazás-szintű fizetési előzmény/napló.
 *
 * Kulcsstruktúra:
 * - hash key: user_id -> egy user összes fizetési eseménye egy partícióban van,
 *   így "add vissza X user előzményeit" mindig egyetlen, olcsó Query (nem Scan).
 * - range key: id = zero-padded epoch millisec + '#' + uuid (lásd
 *   App\Support\SortableId::make()) - ugyanaz a minta, mint a
 *   DynamoMessage/DynamoAuditLog sort_key-jénél. Ez teszi lehetővé, hogy
 *   PaymentRecordService::getForUser() natív ScanIndexForward=false
 *   Query-vel, legújabb elöl adja vissza a rekordokat, a teljes partíció
 *   beolvasása + PHP-s sortByDesc() nélkül. Az updateStatus() emellett
 *   továbbra is ugyanezzel az id-vel, O(1) GetItem-mel találja meg a
 *   "pending" rekordot (a Stripe checkout session metadata-jában elküldött
 *   payment_record_id alapján) - az id formátumának megváltozása ezt nem
 *   érinti, mert az id-t mindenhol opak stringként kezeljük.
 *
 * @property mixed $amount
 * @property mixed $created_at
 * @property mixed $currency
 * @property mixed $id
 * @property mixed $immediate_performance_acknowledged_at
 * @property mixed $immediate_performance_confirmation_sent_at
 * @property mixed $immediate_performance_plan
 * @property mixed $request_country
 * @property mixed $status
 * @property mixed $stripe_checkout_session_id
 * @property mixed $stripe_customer_id
 * @property mixed $stripe_dispute_id
 * @property mixed $stripe_payment_intent_id
 * @property mixed $stripe_subscription_id
 * @property mixed $type
 */
class DynamoPaymentRecord extends DynamoDbModel
{
    use HasOptionalDynamoAttributes;
    use HasQueuedAudits;
    use UsesTestScopedDynamoTable;

    protected $table = 'payments';

    protected $primaryKey = 'user_id';

    protected $compositeKey = ['user_id', 'id'];

    /**
     * A ritka (nem mindig írt) DynamoDB-attribútumok - hiányuk null, lásd HasOptionalDynamoAttributes.
     *
     * @var list<string>
     */
    protected array $optionalAttributes = [
        'stripe_checkout_session_id',
        'stripe_invoice_id',
        'stripe_payment_intent_id',
        'stripe_subscription_id',
        'stripe_customer_id',
        'stripe_dispute_id',
        'stripe_billing_reason',
        'dispute_outcome',
        'immediate_performance_acknowledged_at',
        'immediate_performance_plan',
        'immediate_performance_confirmation_sent_at',
        'request_country',
        'reason',
        'issued_by_admin_id',
        'invoice_id',
        'amount',
        'currency',
    ];

    protected $fillable = [
        'user_id',
        'id',
        'type',
        'status',
        'stripe_checkout_session_id',
        'stripe_invoice_id',
        'stripe_payment_intent_id',
        'stripe_subscription_id',
        'stripe_customer_id',
        'stripe_dispute_id',
        // A saját folyamaton kívül kifizetett Stripe-számla oka (pl. "manual"),
        // lásd StripeWebhookController::recordUninvoicedStripeInvoicePayment().
        'stripe_billing_reason',
        'dispute_outcome',
        'immediate_performance_acknowledged_at',
        'immediate_performance_plan',
        'immediate_performance_confirmation_sent_at',
        // A checkout indításakor felismert ország (a számla helybizonyítéka,
        // lásd PaymentController::locationEvidenceAttributes()).
        'request_country',
        // Az admin kézi visszatérítésének naplóbejegyzése (lásd
        // AdminRefundController::store()): az indok, a kiállító admin és a számla.
        'reason',
        'issued_by_admin_id',
        'invoice_id',
        'amount',
        'currency',
        'created_at',
        'updated_at',
        'day_bucket',
    ];

    /**
     * Csak a megadott mezőket írja (UpdateItem SET), és csak ha a feltétel
     * teljesül - a save() ezzel szemben a beolvasott TELJES elemet írja
     * vissza feltétel nélkül (PutItem), így egy közben beírt módosítást
     * (pl. a checkout közben "succeeded"-re állt státuszt a Stripe-
     * azonosítókkal) felülírna. A feltétel attribútumneveit "#név" =>
     * attribútum, az értékeit ":név" => érték párokkal kell megadni (a
     * "status" a DynamoDB-ben foglalt szó, csak #-es névvel hivatkozható).
     *
     * Siker esetén a modell is az új értékeket tartja, és lefut az
     * "updated" esemény (audit, lásd HasQueuedAudits).
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string>  $conditionNames
     * @param  array<string, mixed>  $conditionValues
     * @return bool false, ha a feltétel nem teljesült (semmi nem íródott)
     */
    public function updateIf(array $attributes, string $conditionExpression, array $conditionNames = [], array $conditionValues = []): bool
    {
        $names = $conditionNames;
        $values = $conditionValues;
        $assignments = [];

        foreach (array_values(array_keys($attributes)) as $index => $attribute) {
            $names["#set{$index}"] = $attribute;
            $values[":set{$index}"] = $attributes[$attribute];
            $assignments[] = "#set{$index} = :set{$index}";
        }

        try {
            $this->getClient()->updateItem([
                'TableName' => $this->getTable(),
                'Key' => DynamoDb::marshalItem(['user_id' => $this->user_id, 'id' => $this->id]),
                'UpdateExpression' => 'SET '.implode(', ', $assignments),
                'ConditionExpression' => $conditionExpression,
                'ExpressionAttributeNames' => $names,
                'ExpressionAttributeValues' => DynamoDb::marshalItem($values),
            ]);
        } catch (DynamoDbException $e) {
            if ($e->getAwsErrorCode() === 'ConditionalCheckFailedException') {
                return false;
            }

            throw $e;
        }

        $this->fill($attributes);
        $this->syncChanges();
        $this->fireModelEvent('updated', false);
        $this->syncOriginal();

        return true;
    }

    /**
     * Csak akkor írja be az elemet (PutItem), ha ezzel a kulccsal még nincs -
     * a save() feltétel nélkül felülírná. Egy determinisztikus azonosítójú
     * rekordot (lásd PaymentRecordService::recordStripeInvoicePayment()) két
     * folyamat is létrehozhat egyszerre, a második nem írhatja felül az elsőt.
     * Siker esetén ugyanúgy lefut a "created" esemény (audit), mint save()-nél.
     *
     * @return bool false, ha a rekord már létezett (semmi nem íródott)
     */
    public function createIfAbsent(): bool
    {
        try {
            $this->getClient()->putItem([
                'TableName' => $this->getTable(),
                'Item' => DynamoDb::marshalItem($this->getAttributes()),
                'ConditionExpression' => 'attribute_not_exists(id)',
            ]);
        } catch (DynamoDbException $e) {
            if ($e->getAwsErrorCode() === 'ConditionalCheckFailedException') {
                return false;
            }

            throw $e;
        }

        $this->exists = true;
        $this->wasRecentlyCreated = true;
        $this->fireModelEvent('created', false);
        $this->syncOriginal();

        return true;
    }
}
