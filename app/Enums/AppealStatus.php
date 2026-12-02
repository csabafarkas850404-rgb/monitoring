<?php

namespace App\Enums;

enum AppealStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Denied = 'denied';
}
