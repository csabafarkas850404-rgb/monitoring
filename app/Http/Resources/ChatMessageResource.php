<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy chat-üzenet (App\Services\ChatService::presentMessage() alakja - a webes
 * chat JSON-ja is ugyanezt adja). Az 'id' a lapozás kurzora: a messages
 * végpont before/after paramétere egy korábban kapott üzenet id-ja. A
 * created_at ISO 8601; a 'read' a címzett olvasottsága.
 *
 * @property array{id: string, match_id: string, sender_id: int, recipient_id: int, body: string, created_at: string, read: bool} $resource
 */
class ChatMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'match_id' => $this->resource['match_id'],
            'sender_id' => $this->resource['sender_id'],
            'recipient_id' => $this->resource['recipient_id'],
            'body' => $this->resource['body'],
            'created_at' => $this->resource['created_at'],
            'read' => $this->resource['read'],
        ];
    }
}
