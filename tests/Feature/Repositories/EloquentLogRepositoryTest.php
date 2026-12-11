<?php

namespace Tests\Feature\Repositories;

use App\Contracts\LogRepository;
use App\DTOs\LogEventData;
use App\Enums\ErrorStatus;
use App\Repositories\EloquentLogRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Repositories\EloquentLogRepository: a logged_events dedup/számlálás,
 * a regresszió utáni újranyitás és a 'console' eredetű dispatch jelöltek.
 */
class EloquentLogRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentLogRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        // A szerződés feloldása a (fékező) ThrottledLogRepository-t adná - a
        // dedup/számlálás logikáját az Eloquent implementáción vizsgáljuk.
        $this->assertInstanceOf(LogRepository::class, app(LogRepository::class));
        $this->repository = new EloquentLogRepository;
    }

    private function data(string $signature = 'sig-1', string $level = 'error', string $origin = 'console', array $context = []): LogEventData
    {
        return new LogEventData($level, 'db', 'Something failed', $context, 'app/Foo.php', 12, $signature, 'monitoring', $origin);
    }

    public function test_a_repeated_signature_increments_the_counter_instead_of_duplicating(): void
    {
        $first = $this->repository->record($this->data());
        $this->assertSame(1, $first->occurrences);

        $second = $this->repository->record($this->data(context: ['k' => 'v']));

        $this->assertSame($first->id, $second->id);
        $this->assertSame(2, $second->fresh()->occurrences);
        $this->assertSame(['k' => 'v'], $second->fresh()->context);
    }

    public function test_the_origin_follows_the_latest_occurrence(): void
    {
        $this->repository->record($this->data(origin: 'console'));
        $event = $this->repository->record($this->data(origin: 'http'));

        $this->assertSame('http', $event->fresh()->origin);
    }

    public function test_a_resolved_event_reopens_when_it_recurs(): void
    {
        $event = $this->repository->record($this->data());
        $this->assertTrue($this->repository->markAsResolved($event->id));
        $this->assertSame(ErrorStatus::Resolved, $event->fresh()->status);

        $this->repository->record($this->data());

        $this->assertSame(ErrorStatus::Open, $event->fresh()->status);
    }

    public function test_only_console_error_level_events_with_an_exception_are_dispatch_candidates(): void
    {
        $exception = ['exception' => ['class' => 'RuntimeException', 'message' => 'x']];

        $candidate = $this->repository->record($this->data('a', 'error', 'console', $exception));
        $this->repository->record($this->data('b', 'error', 'http', $exception));
        $this->repository->record($this->data('c', 'warning', 'console', $exception));
        $this->repository->record($this->data('d', 'error', 'console', []));

        $this->assertSame([$candidate->id], $this->repository->getOpenUndispatched(10)->pluck('id')->all());
    }

    public function test_excluded_exception_classes_and_dispatched_events_are_skipped(): void
    {
        $flaky = $this->repository->record($this->data('a', 'error', 'console', ['exception' => ['class' => 'FlakyTimeout']]));
        $dispatched = $this->repository->record($this->data('b', 'critical', 'console', ['exception' => ['class' => 'RuntimeException']]));
        $this->repository->markDispatched($dispatched->id);

        $this->assertSame([], $this->repository->getOpenUndispatched(10, ['FlakyTimeout'])->pluck('id')->all());
        $this->assertNotNull($dispatched->fresh()->claude_dispatched_at);
        $this->assertSame([$flaky->id], $this->repository->getOpenUndispatched(10)->pluck('id')->all());
    }

    public function test_the_aggregated_list_starts_with_the_most_recently_seen_event(): void
    {
        $old = $this->repository->record($this->data('old'));
        $old->forceFill(['last_seen_at' => now()->subDay()])->save();
        $new = $this->repository->record($this->data('new'));

        $this->assertSame([$new->id, $old->id], $this->repository->paginateAggregated(50)->pluck('id')->all());
        $this->assertNull($this->repository->findById(999999));
    }
}
