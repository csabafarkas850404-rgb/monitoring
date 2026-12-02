<?php

namespace Tests\Unit;

use App\Models\DynamoLegalAcceptance;
use App\Models\User;
use App\Repositories\DynamoLegalAcceptanceRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DynamoLegalAcceptanceRepository::getAcceptanceForUser(): a base tábla
 * user_id szerinti Query-je (GSI nélkül), legújabb elöl, type és region_code
 * szűréssel.
 */
class DynamoLegalAcceptanceLookupTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        DynamoLegalAcceptance::all()->each(fn (DynamoLegalAcceptance $acceptance) => $acceptance->delete());

        parent::tearDown();
    }

    private function accept(int $userId, string $type, string $region, int $version): void
    {
        (new DynamoLegalAcceptanceRepository)->logAcceptance([
            'user_id' => $userId,
            'legal_document_id' => 1,
            'type' => $type,
            'version' => $version,
            'region_code' => $region,
            'country_code' => 'HU',
            'locale' => 'hu',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
        ]);
    }

    public function test_it_returns_the_newest_acceptance_of_the_given_type_and_region(): void
    {
        $user = User::factory()->create();
        $this->accept($user->id, 'terms', 'EU', 1);
        $this->accept($user->id, 'terms', 'EU', 2);
        $this->accept($user->id, 'terms', 'US', 7);
        $this->accept($user->id, 'marketing_consent', 'EU', 5);

        $repository = new DynamoLegalAcceptanceRepository;

        $this->assertSame(2, (int) $repository->getAcceptanceForUser('terms', 'EU', $user->id)->version);
        $this->assertSame(7, (int) $repository->getAcceptanceForUser('terms', 'US', $user->id)->version);
        $this->assertSame(5, (int) $repository->getAcceptanceForUser('marketing_consent', 'EU', $user->id)->version);
    }

    public function test_it_returns_null_without_a_matching_acceptance_and_ignores_other_users(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->accept($otherUser->id, 'terms', 'EU', 3);
        $this->accept($user->id, 'terms', 'EU', 1);

        $repository = new DynamoLegalAcceptanceRepository;

        $this->assertNull($repository->getAcceptanceForUser('terms', 'US', $user->id));
        $this->assertNull($repository->getAcceptanceForUser('privacy_policy', 'EU', $user->id));
        $this->assertSame(1, (int) $repository->getAcceptanceForUser('terms', 'EU', $user->id)->version);
    }

    public function test_an_old_match_is_found_behind_many_newer_non_matching_rows(): void
    {
        $user = User::factory()->create();
        $this->accept($user->id, 'terms', 'EU', 1);

        // A DynamoDB a Limitet a szűrés előtt alkalmazza: egy limit(1)-es lekérdezés itt üres lenne.
        foreach (range(1, 25) as $version) {
            $this->accept($user->id, 'marketing_consent', 'US', $version);
        }

        $this->assertSame(1, (int) (new DynamoLegalAcceptanceRepository)->getAcceptanceForUser('terms', 'EU', $user->id)->version);
    }

    public function test_new_rows_no_longer_carry_the_removed_index_attribute(): void
    {
        $user = User::factory()->create();
        $this->accept($user->id, 'terms', 'EU', 1);

        $this->assertArrayNotHasKey('user_type_region', (new DynamoLegalAcceptanceRepository)->getAcceptanceForUser('terms', 'EU', $user->id)->getAttributes());
    }
}
