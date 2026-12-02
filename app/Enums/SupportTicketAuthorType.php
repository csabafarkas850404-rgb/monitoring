<?php

namespace App\Enums;

enum SupportTicketAuthorType: string
{
    case Admin = 'admin';
    case User = 'user';
}
