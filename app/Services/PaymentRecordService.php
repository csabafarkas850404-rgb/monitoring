<?php

namespace App\Services;

use App\Models\DynamoPaymentRecord;
use App\Support\DynamoQuery;
use App\Support\SortableId;
use BaoPham\DynamoDb\DynamoDbQueryBuilder;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class PaymentRecordService
{
    public const TYPE_ONE_TIME = 'one_time';

    public const TYPE_SUBSCRIPTION = 'subscription';

    public const TYPE_SUBSCRIPTION_RENEWAL = 'subscription_renewal';

    public const TYPE_SUBSCRIPTION_CHANGE = 'subscription_change';

    public const TYPE_SUBSCRIPTION_REFUND = 'subscription_refund';

    public const TYPE_REFUND = 'refund';

    public const TYPE_DISPUTE = 'dispute';

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELED = 'canceled';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_DISPUTED = 'disputed';

    /**
     * "pending" fizetési rekord létrehozása, mielőtt a usert átirányítanánk a Stripe Checkout-ra.
     * Az itt generált id-t a checkout session metadata-jában is elküldjük, hogy a webhook
     * plusz lekérdezés nélkül, közvetlenül meg tudja találni ugyanezt a rekordot.
     *
     * @param  array<string, mixed>  $attributes  a rekordra azonnal kerülő extra mezők (pl. az
     *                                            "azonnali teljesítés" elfogadás bizonyítéka, lásd
     *                                            PaymentController::immediatePerformanceAttributes())
     */
    public function createPending(int $userId, string $type, array $attributes = []): DynamoPaymentRecord
    {
        return $this->write($userId, $type, self::STATUS_PENDING, $attributes);
    }

    /**
     * Egy meglévő (pending) fizetési rekord frissítése - jellemzően webhook feldolgozásakor.
     */
    public function updateStatus(int $userId, string $id, string $status, array $attributes = []): ?DynamoPaymentRecord
    {
        $record = DynamoPaymentRecord::find(['user_id' => $userId, 'id' => $id]);

        if (! $record) {
            return null;
        }

        // Csak a webhookból kapott mezőket írjuk (feltétel nélkül a státuszra:
        // a Stripe szerinti eredmény a mérvadó), nem a teljes beolvasott
        // elemet - lásd DynamoPaymentRecord::updateIf().
        $updated = $record->updateIf(array_merge($attributes, [
            'status' => $status,
            'updated_at' => now()->toIso8601String(),
        ]), 'attribute_exists(id)');

        return $updated ? $record : null;
    }

    /**
     * Új, önálló fizetési esemény naplózása (pl. előfizetés-megújítás vagy -lemondás
     * webhook eseményből, ahol nincs előzőleg létrehozott "pending" rekord).
     */
    public function log(int $userId, string $type, string $status, array $attributes = []): DynamoPaymentRecord
    {
        return $this->write($userId, $type, $status, $attributes);
    }

    /**
     * Egy Stripe-számlához (in_...) kötött fizetési rekord létrehozása vagy
     * kiegészítése, determinisztikus azonosítóval (a számla létrehozási ideje +
     * azonosítója, lásd SortableId::forStripeObject()). A csomagváltás rekordját
     * két, egymástól független folyamat írja, tetszőleges sorrendben: a
     * PaymentController (a user azonnali teljesítésre vonatkozó kérése, lásd
     * WithdrawalRefundService) és a Stripe webhook (a ténylegesen kifizetett
     * összeg és a PaymentIntent). Korábban mindkettő külön sort írt volna, így
     * egy csomagváltás kétszer szerepelt volna az előzményekben és a
     * statisztikában. A második író a meglévő sorba írja a saját, nem null
     * mezőit; a státuszt csak akkor, ha $overwriteStatus igaz (a controller
     * "pending" jelölése nem írhatja vissza a webhook "succeeded"-jét).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function recordStripeInvoicePayment(
        int $userId,
        string $stripeInvoiceId,
        CarbonInterface $invoiceCreatedAt,
        string $type,
        string $status,
        array $attributes = [],
        bool $overwriteStatus = true,
    ): DynamoPaymentRecord {
        $id = SortableId::forStripeObject($invoiceCreatedAt, $stripeInvoiceId);
        $now = now()->toIso8601String();

        $record = new DynamoPaymentRecord(array_merge([
            'user_id' => $userId,
            'id' => $id,
            'type' => $type,
            'status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
            // Lásd write(): a day_bucket-index GSI kulcsa - itt a számla napja,
            // hogy a két író ugyanazt a napot írja.
            'day_bucket' => $invoiceCreatedAt->toDateString(),
        ], $attributes, ['stripe_invoice_id' => $stripeInvoiceId]));

        if ($record->createIfAbsent()) {
            return $record;
        }

        $existing = DynamoPaymentRecord::find(['user_id' => $userId, 'id' => $id]);

        if (! $existing) {
            return $record;
        }

        $existing->updateIf(array_merge(
            array_filter($attributes, fn (mixed $value): bool => $value !== null),
            $overwriteStatus ? ['status' => $status] : [],
            ['updated_at' => $now],
        ), 'attribute_exists(id)');

        return $existing;
    }

    /**
     * Egy "pending" rekord lezárása "canceled" státuszra, ha a checkout nem
     * fejeződött be sikeresen - vagy mert a user maga szakította meg (a
     * cancel_url-en landolt), vagy mert a Stripe Checkout Session lejárt
     * anélkül, hogy bárki bármit tett volna (checkout.session.expired
     * webhook). Csak akkor módosít, ha a rekord MÉG "pending" - ha időközben
     * (pl. egy késve beérkező checkout.session.completed webhook miatt) már
     * "succeeded"-re állt, azt szándékosan nem írjuk felül.
     */
    public function markCanceledIfPending(int $userId, string $id): ?DynamoPaymentRecord
    {
        return $this->closeIfPending($userId, $id, self::STATUS_CANCELED);
    }

    /**
     * Egy "pending" rekord lezárása "failed" státuszra, ha egy késleltetett
     * fizetési mód (pl. SEPA-terhelés) terhelése elbukott - lásd
     * StripeWebhookController::handleCheckoutSessionAsyncPaymentFailed().
     * Mint markCanceledIfPending(): csak a még "pending" rekordot módosítja.
     */
    public function markFailedIfPending(int $userId, string $id): ?DynamoPaymentRecord
    {
        return $this->closeIfPending($userId, $id, self::STATUS_FAILED);
    }

    private function closeIfPending(int $userId, string $id, string $status): ?DynamoPaymentRecord
    {
        $record = DynamoPaymentRecord::find(['user_id' => $userId, 'id' => $id]);

        if (! $record || $record->status !== self::STATUS_PENDING) {
            return null;
        }

        // A "még pending" feltételt maga a DynamoDB-írás ellenőrzi: a fenti
        // olvasás és az írás között egy checkout.session.completed webhook
        // "succeeded"-re állíthatta - azt (a Stripe-azonosítókkal együtt) nem
        // írhatjuk felül.
        $closed = $record->updateIf([
            'status' => $status,
            'updated_at' => now()->toIso8601String(),
        ], '#status = :pending', ['#status' => 'status'], [':pending' => self::STATUS_PENDING]);

        return $closed ? $record : null;
    }

    /**
     * Visszatérítés naplózása a `charge.refunded` webhookból, ha még nincs
     * ugyanerre a payment_intentre, ugyanekkora összeggel meglévő bejegyzés.
     * Ez safety-net a VoluntaryRefundService::refundCurrentPeriod() saját (szinkron)
     * naplózása mellé - azt a sikeres esetben ez itt nem duplikálja
     * (ugyanaz a payment_intent + összeg már szerepel), de lefedi azt a két
     * esetet, amit a controller-oldali naplózás nem: (1) ha az elhasalt, (2)
     * ha a visszatérítést nem a controller indította, hanem valaki kézzel a
     * Stripe Dashboardból (pl. egyszeri fizetésre, amire az appban egyáltalán
     * nincs saját visszatérítés-flow).
     */
    public function logRefundIfNotAlreadyLogged(int $userId, string $paymentIntentId, int $amountRefunded, string $currency): void
    {
        $alreadyLogged = $this->getForUser($userId)->contains(
            fn (DynamoPaymentRecord $r) => $r->stripe_payment_intent_id === $paymentIntentId
                && in_array($r->type, [self::TYPE_SUBSCRIPTION_REFUND, self::TYPE_REFUND], true)
                && (int) $r->amount === $amountRefunded
        );

        if ($alreadyLogged) {
            return;
        }

        $this->log($userId, self::TYPE_REFUND, self::STATUS_REFUNDED, [
            'stripe_payment_intent_id' => $paymentIntentId,
            'amount' => $amountRefunded,
            'currency' => $currency,
        ]);
    }

    /**
     * Bankkártya-vitatás (chargeback) megnyitásának naplózása
     * (`charge.dispute.created`). Idempotens a Stripe dispute id alapján -
     * ha a webhook duplikálva érkezik (Stripe redelivery), nem naplóz
     * kétszer.
     */
    public function logDisputeOpened(int $userId, ?string $paymentIntentId, int $amount, string $currency, string $stripeDisputeId): void
    {
        $alreadyLogged = $this->getForUser($userId)->contains(
            fn (DynamoPaymentRecord $r) => $r->stripe_dispute_id === $stripeDisputeId && $r->status === self::STATUS_DISPUTED
        );

        if ($alreadyLogged) {
            return;
        }

        $this->log($userId, self::TYPE_DISPUTE, self::STATUS_DISPUTED, [
            'stripe_payment_intent_id' => $paymentIntentId,
            'stripe_dispute_id' => $stripeDisputeId,
            'amount' => $amount,
            'currency' => $currency,
        ]);
    }

    /**
     * Bankkártya-vitatás lezárásának naplózása (`charge.dispute.closed`) - a
     * saját `status` mezőnk a Stripe végeredmény alapján `succeeded` (a
     * kereskedő nyert, a pénz nála marad) vagy `refunded` (a kereskedő
     * vesztett, vagy más módon zárult - a pénz elveszett, akárcsak egy
     * visszatérítésnél), a pontos Stripe-státuszt (`won`/`lost`/
     * `warning_closed`/stb.) emellett a `dispute_outcome` attribútum őrzi.
     * Idempotens a Stripe dispute id + a felvett `status` alapján.
     */
    public function logDisputeClosed(int $userId, ?string $paymentIntentId, int $amount, string $currency, string $stripeDisputeId, string $disputeOutcome): void
    {
        $status = $disputeOutcome === 'won' ? self::STATUS_SUCCEEDED : self::STATUS_REFUNDED;

        $alreadyLogged = $this->getForUser($userId)->contains(
            fn (DynamoPaymentRecord $r) => $r->stripe_dispute_id === $stripeDisputeId && $r->status === $status
        );

        if ($alreadyLogged) {
            return;
        }

        $this->log($userId, self::TYPE_DISPUTE, $status, [
            'stripe_payment_intent_id' => $paymentIntentId,
            'stripe_dispute_id' => $stripeDisputeId,
            'amount' => $amount,
            'currency' => $currency,
            'dispute_outcome' => $disputeOutcome,
        ]);
    }

    /**
     * Egyetlen fizetési rekord lekérdezése a tulajdonos user_id-jával együtt
     * (O(1) GetItem, ugyanaz a composite kulcs, mint updateStatus()/
     * markCanceledIfPending()-nél) - a payment.status pollingnak
     * (PaymentController::status()) ez garantálja, hogy egy user csak a
     * SAJÁT rekordjának állapotát kérdezheti le, más user id-jét megadva
     * null jön vissza, nem a másik user rekordja.
     */
    public function findForUser(int $userId, string $id): ?DynamoPaymentRecord
    {
        return DynamoPaymentRecord::find(['user_id' => $userId, 'id' => $id]);
    }

    /**
     * A userhez tartozó összes fizetési rekord lekérdezése, legújabb elöl.
     *
     * Natív ScanIndexForward=false Query a partition key-en (nem Scan) - mivel
     * az id (range key) mostantól időrendben rendezhető (lásd App\Support\SortableId),
     * a DynamoDB már eleve csökkenő időrendben adja vissza a találatokat, nincs
     * szükség a teljes partíció beolvasására + PHP-s sortByDesc('created_at')-ra
     * (ahogy korábban PaymentController::history() tette).
     */
    public function getForUser(int $userId): Collection
    {
        // @var: lásd App\Support\DynamoQuery docblockja (IDE-segítség a
        // csomag imprecíz Builder-típusa miatt).
        /** @var DynamoDbQueryBuilder $rawQuery */
        $rawQuery = DynamoPaymentRecord::query()->where('user_id', $userId);

        return DynamoQuery::reverseChronological($rawQuery)->get();
    }

    private function write(int $userId, string $type, string $status, array $attributes = []): DynamoPaymentRecord
    {
        $timestamp = now();

        $record = new DynamoPaymentRecord(array_merge([
            'user_id' => $userId,
            'id' => SortableId::make($timestamp),
            'type' => $type,
            'status' => $status,
            'created_at' => $timestamp->toIso8601String(),
            'updated_at' => $timestamp->toIso8601String(),
            // Lásd App\Services\TransactionAnalyticsService::scanAll()
            // docblockja - a day_bucket-index GSI hash kulcsa, naponkénti
            // Query-hez.
            'day_bucket' => $timestamp->toDateString(),
        ], $attributes));

        $record->save();

        return $record;
    }
}
