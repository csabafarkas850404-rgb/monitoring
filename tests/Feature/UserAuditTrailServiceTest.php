<?php

namespace Tests\Feature;

use App\Enums\SupportTicketAuthorType;
use App\Models\DynamoUserMatch;
use App\Models\Profile;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserRegion;
use App\Models\WithdrawalRequest;
use App\Services\PhoneCodeService;
use App\Services\UserAuditTrailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mely audit-partíciók tartoznak egy userhez - erre épül az admin
 * "Felhasználóra keresés", a GDPR export és a fiók törléskori redakció.
 */
class UserAuditTrailServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resolves_the_users_own_records_of_every_personal_type(): void
    {
        $user = User::factory()->create(['email' => 'Trail.User@example.com']);
        $user->setVerifiedPhone('+36301234567');
        $user->save();
        $otherUser = User::factory()->create();
        $subscription = $user->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_trail', 'stripe_status' => 'active', 'stripe_price' => 'price_basic', 'quantity' => 1]);
        $region = UserRegion::recordRegion($user->id, 'EU');
        UserRegion::recordRegion($otherUser->id, 'EU');
        $ticket = SupportTicket::create(['user_id' => $user->id, 'original_locale' => 'hu', 'original_body' => 'Kérdés']);
        $reply = SupportTicketReply::create(['support_ticket_id' => $ticket->id, 'author_type' => SupportTicketAuthorType::Admin, 'body' => 'Válasz']);
        $withdrawal = WithdrawalRequest::factory()->create(['user_id' => $user->id]);
        WithdrawalRequest::factory()->create(['user_id' => $otherUser->id]);

        $profile = $user->profile;
        UserBlock::create(['blocker_id' => $user->id, 'blocked_id' => $otherUser->id]);
        UserBlock::create(['blocker_id' => $otherUser->id, 'blocked_id' => $user->id]);
        UserBlock::create(['blocker_id' => $otherUser->id, 'blocked_id' => User::factory()->create()->id]);

        $ids = app(UserAuditTrailService::class)->resolveAllIds($user);

        $this->assertSame([$profile->getKey()], $ids[Profile::class]);
        $this->assertSame([$user->id], $ids[Profile::class]);
        $this->assertEqualsCanonicalizing(["{$user->id}:{$otherUser->id}", "{$otherUser->id}:{$user->id}"], $ids[UserBlock::class]);

        $this->assertSame([$subscription->id], $ids[Subscription::class]);
        $this->assertSame([$user->id], $ids[UserRegion::class]);
        $this->assertSame([$region->getKey()], $ids[UserRegion::class]);
        $this->assertSame([$ticket->id], $ids[SupportTicket::class]);
        $this->assertSame([$reply->id], $ids[SupportTicketReply::class]);
        $this->assertSame([$withdrawal->id], $ids[WithdrawalRequest::class]);
        $this->assertSame([$user->id], $ids[DynamoUserMatch::class]);
        $this->assertSame(['trail.user@example.com', PhoneCodeService::AUDIT_ID_PREFIX.$user->phone_hash], $ids[UserAuditTrailService::AUTH_EVENT_TYPE]);
    }
}
