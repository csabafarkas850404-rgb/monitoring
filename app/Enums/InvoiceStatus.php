<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Pending = 'pending';
    case Issued = 'issued';
    case Sent = 'sent';
    case Cancelled = 'cancelled';
    case Failed = 'failed';
}
