<?php

namespace App\Http\Resources;

use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Support\Localization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy támogatási jegy. A listában csak az összefoglaló mezők vannak; a
 * részletekben ('replies' betöltve) az eredeti szöveg és az admin válaszai is.
 * A jegyben a user tovább nem ír (egyirányú csatorna, lásd a webes
 * SupportTicketController): az admin válaszát e-mailben is megkapja.
 * A category.title a kérés nyelvén; a státusz: open, answered, closed.
 *
 * @mixin SupportTicket
 */
class SupportTicketResource extends JsonResource
{
    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'status' => $this->status->value,
            'category' => $this->category === null ? null : [
                'key' => $this->category->key,
                'title' => Localization::pick($this->category->title),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            $this->mergeWhen($this->relationLoaded('replies'), fn () => [
                'body' => $this->original_body,
                'replies' => $this->replies->map(fn (SupportTicketReply $reply): array => [
                    'id' => $reply->id,
                    'author' => $reply->author_type->value,
                    'body' => $reply->body,
                    'created_at' => $reply->created_at?->toIso8601String(),
                ])->all(),
            ]),
        ];
    }
}
