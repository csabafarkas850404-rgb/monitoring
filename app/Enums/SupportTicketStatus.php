<?php

namespace App\Enums;

enum SupportTicketStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('support.status.open'),
            self::Answered => __('support.status.answered'),
            self::Closed => __('support.status.closed'),
        };
    }

    /**
     * A státusz-jelvény Bootstrap háttérszín-osztálya: a nyitott (válaszra
     * váró) ticket kiemelt, a megválaszolt semleges, a lezárt halvány.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Open => 'text-bg-warning',
            self::Answered => 'text-bg-primary',
            self::Closed => 'text-bg-secondary',
        };
    }
}
