<?php

namespace App\Models;

use App\Enums\SupportTicketAuthorType;
use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['support_ticket_id', 'author_type', 'author_id', 'body'])]
class SupportTicketReply extends Model
{
    use HasQueuedAudits;

    protected function casts(): array
    {
        return [
            'author_type' => SupportTicketAuthorType::class,
        ];
    }

    /**
     * @return BelongsTo<SupportTicket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
