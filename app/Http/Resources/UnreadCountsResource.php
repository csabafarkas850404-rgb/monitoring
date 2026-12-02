<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A két olvasatlan-számláló (App\Services\UnreadCountsService::forUser()): az
 * olvasatlan chat-üzenetek és az értesítések száma - az app ikonjelvényéhez és
 * a fülek jelvényeihez. Az értesítés-számláló legfeljebb 200-ig számol.
 *
 * @property array{chat: int, notifications: int} $resource
 */
class UnreadCountsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'chat' => $this->resource['chat'],
            'notifications' => $this->resource['notifications'],
        ];
    }
}
