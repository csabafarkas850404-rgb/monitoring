<?php

namespace App\Enums;

/**
 * A számlázási ügyfél típusa: magánszemély vagy cég (adóalany).
 */
enum BillingCustomerType: string
{
    case Individual = 'individual';
    case Company = 'company';
}
