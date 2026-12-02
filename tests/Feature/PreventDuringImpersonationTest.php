<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Az admin átjelentkezése alatt a pénzmozgással járó, a számlázási adatokat
 * módosító, visszafordíthatatlan és hozzájárulást adó végpontok tiltottak -
 * lásd App\Http\Middleware\PreventDuringImpersonation. A middleware a Stripe-
 * és DB-műveletek ELŐTT áll meg (a tesztben nincs Stripe-dublőr: ha a kérés
 * továbbjutna, más hibával zárulna).
 */
class PreventDuringImpersonationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function guardedActions(): array
    {
        return [
            'one-time checkout' => ['post', '/payment/one-time', []],
            'subscription checkout or upgrade' => ['post', '/payment/subscription', ['plan' => 'premium']],
            'event invite checkout' => ['post', '/payment/event-invite-subscription', ['plan' => 'premium']],
            'subscription cancellation' => ['post', '/subscription/cancel', []],
            'self-service refund' => ['post', '/subscription/refund', []],
            'statutory withdrawal' => ['post', '/subscription/withdrawal', []],
            'stripe billing portal' => ['get', '/subscription/portal', []],
            'billing details' => ['post', '/billing', ['name' => 'Más Név']],
            'account deletion' => ['delete', '/account', ['acknowledge_deletion' => 1]],
            'marketing consent' => ['post', '/account/marketing-consent', []],
            'marketing consent withdrawal' => ['delete', '/account/marketing-consent', []],
            'legal acceptance' => ['post', '/compliance/accept', []],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('guardedActions')]
    public function test_an_impersonating_admin_cannot_act_in_the_users_name(string $method, string $uri, array $payload): void
    {
        $user = User::factory()->compliant()->create();

        $response = $this->actingAs($user)
            ->withSession([AuditContext::IMPERSONATOR_SESSION_KEY => 1])
            ->from('/account')
            ->{$method}($uri, $payload);

        $response->assertRedirect('/account');
        $response->assertSessionHas('error', __('admin.users.impersonation_action_blocked'));
        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_a_json_request_of_an_impersonating_admin_is_forbidden(): void
    {
        $user = User::factory()->compliant()->create();

        $this->actingAs($user)
            ->withSession([AuditContext::IMPERSONATOR_SESSION_KEY => 1])
            ->postJson('/subscription/cancel')
            ->assertForbidden()
            ->assertJson(['message' => __('admin.users.impersonation_action_blocked')]);
    }
}
