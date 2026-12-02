<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A támogatási chatbot válasza. A 'reply' null, ha az AI nincs konfigurálva
 * vagy hibázott: az app ilyenkor egyből a jegy beküldését ajánlja fel.
 *
 * @property array{reply: ?string} $resource
 */
class SupportChatReplyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['reply' => $this->resource['reply']];
    }
}
