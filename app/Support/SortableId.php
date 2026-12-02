<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Lexikografikusan (tehát DynamoDB range/sort key-ként is) időrendben
 * rendezhető azonosító: zero-padded epoch milliszekundum + '#' + uuid - ezt
 * használja a DynamoPaymentRecord, DynamoUserNotification és DynamoMessage
 * sort/range key-je (lásd App\Services\PaymentRecordService,
 * UserNotificationService, ChatService). Az uuid rész csak az egyediséget
 * garantálja (ha két rekord ugyanabban a milliszekundumban jönne létre), a
 * rendezésben nem vesz részt.
 */
class SortableId
{
    public static function make(CarbonInterface $timestamp): string
    {
        return sprintf('%013d#%s', $timestamp->valueOf(), (string) Str::uuid());
    }

    /**
     * Determinisztikus változat egy Stripe-objektumhoz (pl. egy in_... számlához):
     * ugyanabból az objektumból mindig ugyanaz az azonosító, így két, egymástól
     * független folyamat (lásd PaymentRecordService::recordStripeInvoicePayment())
     * ugyanazt a rekordot találja meg, és a rendezés is az objektum létrehozási
     * ideje szerinti marad.
     */
    public static function forStripeObject(CarbonInterface $createdAt, string $stripeId): string
    {
        return sprintf('%013d#%s', $createdAt->valueOf(), $stripeId);
    }
}
