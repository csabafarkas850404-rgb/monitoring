<?php

namespace App\Http\Resources;

use App\Models\DynamoUserNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy értesítés. Az olvasottnak jelölt értesítést a rendszer törli, ezért a
 * listában minden elem olvasatlan, olvasottsági mező nincs. Az 'id' a
 * lapozás kurzora és az olvasottnak jelölés azonosítója. A 'url' a webes
 * útvonal (vagy teljes URL); az app a 'type' és a 'related_user_id' alapján
 * a saját képernyőjére vigye a usert.
 *
 * @mixin DynamoUserNotification
 *
 * @property-read string $sort_key
 * @property-read string $type
 * @property-read string $title
 * @property-read string $body
 * @property-read string|null $url
 * @property-read int|null $related_user_id
 * @property-read string $created_at
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->sort_key,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'related_user_id' => $this->related_user_id,
            'created_at' => $this->created_at,
        ];
    }
}
