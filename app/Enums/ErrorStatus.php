<?php

namespace App\Enums;

enum ErrorStatus: string
{
    case Open = 'OPEN';
    case Resolved = 'RESOLVED';
}
