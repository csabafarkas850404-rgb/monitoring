<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy match a listában (App\Services\MatchesService::
 * getMatchesForUserWithDetails() egy eleme - a chat áttekintő és a webes
 * Matches oldal is ugyanezt az adatot használja). A last_message.body null, ha
 * az üzenet már lejárt (expired).
 *
 * @property array{user_id: int, name: string, avatar_url: ?string, match_id: string, matched_at: string, has_conversation: bool, last_message: ?array<string, mixed>, same_region: bool} $resource
 */
class MatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $lastMessage = $this->resource['last_message'];

        return [
            'user_id' => $this->resource['user_id'],
            'name' => $this->resource['name'],
            'avatar_url' => $this->resource['avatar_url'],
            'match_id' => $this->resource['match_id'],
            'matched_at' => $this->resource['matched_at'],
            'has_conversation' => $this->resource['has_conversation'],
            'last_message' => $lastMessage === null ? null : [
                'id' => $lastMessage['id'],
                'body' => $lastMessage['body'],
                'sender_id' => $lastMessage['sender_id'],
                'created_at' => $lastMessage['created_at'],
                'read' => $lastMessage['read'],
                'expired' => $lastMessage['expired'],
            ],
            'same_region' => $this->resource['same_region'],
        ];
    }
}
