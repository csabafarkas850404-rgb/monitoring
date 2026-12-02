<?php

namespace Tests\Feature;

use App\Support\BatchedCacheForget;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BatchedCacheForgetTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function stores(): array
    {
        return [
            'Redis (pipeline)' => ['redis'],
            'array (kulcsonként)' => ['array'],
        ];
    }

    #[DataProvider('stores')]
    public function test_it_forgets_the_given_keys_and_their_memoized_values_only(string $store): void
    {
        config(['cache.default' => $store]);
        Cache::put('batched-forget-test:a', 'A', 60);
        Cache::put('batched-forget-test:b', 'B', 60);
        Cache::put('batched-forget-test:kept', 'K', 60);
        Cache::memo()->get('batched-forget-test:a');

        BatchedCacheForget::keys('batched-forget-test:a', 'batched-forget-test:b');

        $this->assertNull(Cache::memo()->get('batched-forget-test:a'));
        $this->assertNull(Cache::get('batched-forget-test:b'));
        $this->assertSame('K', Cache::get('batched-forget-test:kept'));

        Cache::forget('batched-forget-test:kept');
    }

    public function test_the_redis_connection_answers_normally_after_the_batch(): void
    {
        config(['cache.default' => 'redis']);

        BatchedCacheForget::keys('batched-forget-test:x', 'batched-forget-test:y');
        Cache::put('batched-forget-test:after', 'ok', 60);

        $this->assertSame('ok', Cache::get('batched-forget-test:after'));

        Cache::forget('batched-forget-test:after');
    }
}
