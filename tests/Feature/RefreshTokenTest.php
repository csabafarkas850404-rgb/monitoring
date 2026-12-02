<?php

namespace Tests\Feature;

use App\Models\RefreshToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Models\RefreshToken::prunable() - a napi model:prune (routes/console.php).
 */
class RefreshTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_pruning_deletes_expired_sessions_and_keeps_active_ones(): void
    {
        $active = RefreshToken::factory()->create();
        RefreshToken::factory()->expired()->create();

        $this->artisan('model:prune', ['--model' => [RefreshToken::class]])->assertSuccessful();

        $this->assertSame([$active->id], RefreshToken::query()->pluck('id')->all());
    }
}
