<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PhoneLoginStepUpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A régóta nem igazolt szám e-mailes megerősítésének challenge_id-hez kötött
 * változata (mobil API): a függő megerősítés csak ugyanazzal a challenge_id-vel,
 * ugyanannak a usernek, egyszer és a belépő link élettartamán belül zárható le.
 * A session-kötött ág a PhoneLoginControllerTest-ben van.
 */
class PhoneLoginStepUpServiceTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPhone(): User
    {
        $user = User::factory()->create();
        $user->setVerifiedPhone('+36301234567');
        $user->save();

        return $user;
    }

    public function test_the_pending_confirmation_completes_with_the_same_challenge_id_only_once(): void
    {
        $service = app(PhoneLoginStepUpService::class);
        $user = $this->userWithPhone();
        $this->travel(91)->days();
        $service->rememberForChallenge($user, 'challenge-a');

        $this->assertFalse($service->completeForChallenge($user, 'challenge-b'));
        $this->assertTrue($service->completeForChallenge($user, 'challenge-a'));
        $this->assertTrue($user->fresh()->phone_verified_at->isToday());
        $this->assertFalse($service->completeForChallenge($user, 'challenge-a'));
    }

    public function test_another_user_cannot_complete_the_pending_confirmation(): void
    {
        $service = app(PhoneLoginStepUpService::class);
        $service->rememberForChallenge($this->userWithPhone(), 'challenge-a');

        $this->assertFalse($service->completeForChallenge(User::factory()->create(), 'challenge-a'));
    }

    public function test_the_pending_confirmation_expires_with_the_login_link(): void
    {
        $service = app(PhoneLoginStepUpService::class);
        $user = $this->userWithPhone();
        $service->rememberForChallenge($user, 'challenge-a');

        $this->travel((int) config('login.email_link.ttl_minutes') + 1)->minutes();

        $this->assertFalse($service->completeForChallenge($user, 'challenge-a'));
    }

    public function test_a_changed_phone_number_invalidates_the_pending_confirmation(): void
    {
        $service = app(PhoneLoginStepUpService::class);
        $user = $this->userWithPhone();
        $service->rememberForChallenge($user, 'challenge-a');
        $user->setVerifiedPhone('+36309999999');
        $user->save();

        $this->assertFalse($service->completeForChallenge($user, 'challenge-a'));
    }
}
