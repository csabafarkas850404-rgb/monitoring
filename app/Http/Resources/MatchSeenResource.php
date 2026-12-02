<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A matchek megnyitásakor (POST /api/v1/matches/mark-seen) olvasottá tett "új
 * match" értesítések: az érintett matchelt userek id-i (az app ezeket jelöli
 * "Új"-nak), és az olvasatlan értesítések új száma.
 *
 * @property array{new_match_user_ids: list<int>, unread_count: int} $resource
 */
class MatchSeenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'new_match_user_ids' => $this->resource['new_match_user_ids'],
            'unread_count' => $this->resource['unread_count'],
        ];
    }
}
