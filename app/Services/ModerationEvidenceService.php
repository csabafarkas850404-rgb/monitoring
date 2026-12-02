<?php

namespace App\Services;

use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Support\DynamoQuery;

/**
 * A jelentés (UserSafetyService::report()) pillanatában elmenti a két user
 * beszélgetését - a DynamoDB "messages" táblának 1 órás TTL-je van
 * (config('chat.message_ttl_seconds')), enélkül a bizonyíték elveszne, mire
 * egy admin ténylegesen megnézné a jelentést (lásd UserReport::evidence_snapshot).
 *
 * SZÁNDÉKOSAN nem a ChatService-t hívja: az UserSafetyService (ezen a
 * szolgáltatáson keresztül) -> ChatService -> UserSafetyService kört
 * alkotna (a ChatService konstruktora is UserSafetyService-t vár, az
 * isBlocked() ellenőrzéshez), ezért itt közvetlenül, a ChatService::
 * getConversation()-jével megegyező (de UserSafetyService-független)
 * lekérdezéssel olvassuk a DynamoDB-t.
 */
class ModerationEvidenceService
{
    /**
     * $reporterId/$reportedId - szándékosan nyers ID, nem User modell: a
     * hívó (UserSafetyService::report()) már ismeri mindkét ID-t, egy teljes
     * User-betöltés (a users tábla felesleges terhelése) itt semmit nem adna
     * hozzá, csak ->id-t olvasnánk ki belőle.
     *
     * @return list<array{sender_id: int, recipient_id: int, body: string, created_at: string}>
     */
    public function snapshotConversation(int $reporterId, int $reportedId, DynamoUserMatch|false|null $knownMatch = false): array
    {
        // $knownMatch: a hívó által ebben a kérésben már beolvasott match-sor
        // (null = tudottan nincs match); false esetén itt olvassuk be.
        $match = $knownMatch === false
            ? DynamoUserMatch::find(['user_id' => $reporterId, 'matched_user_id' => $reportedId])
            : $knownMatch;

        if (! $match) {
            // Nincs (már) match a két user között - nincs mit elmenteni, a
            // jelentés attól még létrejön, csak üres bizonyítékkal.
            return [];
        }

        $limit = (int) config('moderation.evidence_snapshot_limit');

        // $match a $reporterId SAJÁT match-sora, tehát home_region_code az ő
        // saját (frozen) régiója - lásd App\Models\DynamoUserMatch és
        // App\Models\DynamoMessage docblockja: a dual-write logika garantálja,
        // hogy ott minden saját üzenetéről (küldött és kapott is) van másolat.
        $messages = DynamoQuery::reverseChronological(
            DynamoMessage::onRegion($match->home_region_code)->where('match_id', $match->match_id)
        )->limit($limit)->get();

        return $messages
            ->reverse()
            ->values()
            ->map(fn (DynamoMessage $message) => [
                'sender_id' => $message->sender_id,
                'recipient_id' => $message->recipient_id,
                'body' => $message->body,
                'created_at' => $message->created_at,
            ])
            ->all();
    }
}
