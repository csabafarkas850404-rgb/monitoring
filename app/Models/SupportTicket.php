<?php

namespace App\Models;

use App\Enums\SupportTicketStatus;
use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// translated_body SZÁNDÉKOSAN nincs a lenti listában - kizárólag
// App\Jobs\TranslateSupportTicketJob írja, direkt property-írással (lásd
// App\Jobs\TriageUserReportJob mintáját), sosem tömeges kitöltéssel.
#[Fillable(['user_id', 'guest_email', 'faq_category_id', 'subject', 'original_locale', 'original_body', 'chat_transcript', 'status', 'closed_at'])]
class SupportTicket extends Model
{
    use HasQueuedAudits;

    protected function casts(): array
    {
        return [
            'chat_transcript' => 'array',
            'status' => SupportTicketStatus::class,
            'closed_at' => 'datetime',
        ];
    }

    /**
     * A vendég e-mail-címe kisbetűsítve tárolódik, hogy a "saját jegyeim"
     * lekérdezés (User::visibleSupportTickets()) sima egyenlőséggel, a
     * guest_email indexen kereshessen - a korábbi LOWER(guest_email) feltétel
     * minden listázásnál a teljes táblát olvasta.
     *
     * @return Attribute<?string, ?string>
     */
    protected function guestEmail(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : mb_strtolower(trim($value)),
        );
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<FaqCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(FaqCategory::class, 'faq_category_id');
    }

    /**
     * @return HasMany<SupportTicketReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(SupportTicketReply::class)->orderBy('created_at');
    }

    /**
     * A ticket-hez tartozó email cím, függetlenül attól, hogy regisztrált
     * userhez vagy vendéghez tartozik-e - App\Notifications\
     * SupportTicketReplyNotification ezt használja a kézbesítéshez.
     */
    public function recipientEmail(): ?string
    {
        return $this->user?->email ?? $this->guest_email;
    }

    public function recipientLocale(): string
    {
        return $this->user?->locale ?? $this->original_locale;
    }
}
