<?php

namespace App\Enums;

/**
 * Az önkéntes (goodwill) visszatérítés eredménye - lásd
 * App\Services\VoluntaryRefundService::refundCurrentPeriod().
 */
enum VoluntaryRefundOutcome
{
    /** Ugyanezzel az e-mail-címmel vagy kártyával korábban törölt, vásárlással rendelkező fiók után nincs újabb önkiszolgáló visszatérítés. */
    case RepeatPurchaseBlocked;

    case NoActiveSubscription;

    /** Nem ismert a számlázási időszak vagy a kifizetés, ami alapján számolni lehetne. */
    case CalculationFailed;

    /** A policy szerint nincs visszajáró összeg (pl. az időszak már letelt). */
    case NothingToRefund;

    /** Erre a kifizetésre már volt visszatérítés - egy kifizetésre legfeljebb egy önkiszolgáló visszatérítés jár. */
    case AlreadyRefunded;

    /** Egy másik, egyidejű kérés még dolgozik ugyanennek a usernek a visszatérítésén (nem kaptuk meg a zárat). */
    case InProgress;

    /** A Stripe elutasította a visszautalást - az előfizetés változatlan. */
    case StripeRefundFailed;

    /** A pénz visszament, de az előfizetés lezárása a Stripe-on elbukott. */
    case RefundedButCancelFailed;

    /**
     * Az időszak kifizetései közül (pl. az időszak díja és egy csomagváltás
     * különbözete) csak egy részét sikerült visszautalni - a többit a
     * hibajelentés alapján kézzel kell pótolni. Az előfizetés így is lezárul.
     */
    case PartiallyRefunded;

    case Refunded;
}
