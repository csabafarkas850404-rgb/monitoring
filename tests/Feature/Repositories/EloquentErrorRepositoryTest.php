<?php

namespace Tests\Feature\Repositories;

use App\Contracts\ErrorRepository;
use App\DTOs\ErrorData;
use App\Enums\ErrorStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/**
 * App\Repositories\EloquentErrorRepository: a reported_errors rögzítése
 * (dedup aláírás szerint), a regresszió utáni újranyitás és a Claude-
 * dispatch jelöltek (nyitott, még nem dispatchelt, cooldown).
 */
class EloquentErrorRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private ErrorRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(ErrorRepository::class);
    }

    /**
     * A signature exception_class+file+SOR alapú (lásd ErrorData::
     * fromThrowable()): az újra-előforduláshoz EGY közös forrássorról kell
     * létrehozni a kivételt, hogy ugyanannak a hibának a visszatéréseként
     * dedupolódjon. Teszt-helpereként minden teszt a sajátját használja.
     */
    private function recurringBug(string $message, int $variant): RuntimeException
    {
        return match ($variant) {
            1 => new RuntimeException($message),
            2 => new RuntimeException($message),
            3 => new RuntimeException($message),
            default => new RuntimeException($message),
        };
    }

    public function test_it_maps_the_route_name_and_opens_the_error(): void
    {
        $error = $this->repository->findOrCreate(ErrorData::fromThrowable(new RuntimeException('Tracking failure', 500), 'dashboard.view'));

        $this->assertSame('dashboard.view', $error->route_name);
        $this->assertSame(ErrorStatus::Open, $error->status);
    }

    public function test_the_source_defaults_to_the_app_slug_for_throwable_reports(): void
    {
        config()->set('app.slug', 'my-product');

        $error = $this->repository->findOrCreate(ErrorData::fromThrowable(new RuntimeException('Tracking failure')));

        $this->assertSame('my-product', $error->source);
    }

    public function test_it_accepts_external_reports_with_their_own_source(): void
    {
        $error = $this->repository->findOrCreate(ErrorData::fromExternalReport([
            'exception_class' => 'TypeError',
            'message' => 'Cannot read properties of undefined',
            'file' => 'src/ws/wsServer.js',
            'line' => 139,
            'context' => 'ws.message',
            'trace_id' => 'instance-abc',
        ], 'booker-node'));

        $this->assertSame('booker-node', $error->source);
        $this->assertSame('ws.message', $error->route_name);
        $this->assertSame('instance-abc', $error->trace_id);
        $this->assertSame('src/ws/wsServer.js', $error->file);
    }

    public function test_it_stores_and_refreshes_the_trace_id(): void
    {
        $first = $this->repository->findOrCreate(ErrorData::fromThrowable($this->recurringBug('a', 1), 'x', 'trace-abc-123'));
        $this->assertSame('trace-abc-123', $first->trace_id);

        $again = $this->repository->findOrCreate(ErrorData::fromThrowable($this->recurringBug('a', 1), 'x', 'trace-new'));
        $this->assertSame($first->id, $again->id);
        $this->assertSame('trace-new', $again->fresh()->trace_id);
    }

    public function test_it_only_returns_open_errors_that_have_not_been_dispatched_yet(): void
    {
        $open = $this->repository->findOrCreate(ErrorData::fromThrowable(new RuntimeException('Open failure')));
        $alreadyDispatched = $this->repository->findOrCreate(ErrorData::fromThrowable(new LogicException('Dispatched failure')));
        $this->repository->markDispatched($alreadyDispatched->id);
        $resolved = $this->repository->findOrCreate(ErrorData::fromThrowable(new \DomainException('Resolved failure')));
        $this->repository->markAsResolved($resolved->id);

        $ids = $this->repository->getOpenUndispatched(10)->pluck('id');

        $this->assertTrue($ids->contains($open->id));
        $this->assertFalse($ids->contains($alreadyDispatched->id));
        $this->assertFalse($ids->contains($resolved->id));
    }

    public function test_the_excluded_exception_classes_do_not_occupy_the_dispatch_batch(): void
    {
        $flaky1 = $this->repository->findOrCreate(ErrorData::fromThrowable(new RuntimeException('Flaky #1')));
        $flaky2 = $this->repository->findOrCreate(ErrorData::fromThrowable(new RuntimeException('Flaky #2')));
        $real = $this->repository->findOrCreate(ErrorData::fromThrowable(new LogicException('Real bug')));

        // batch_size=2, két kizárt hiba VAN a táblában - a valódi hibának így
        // is bele kell férnie a limitbe, a kizártak pedig OPEN-en maradnak.
        $ids = $this->repository->getOpenUndispatched(2, [RuntimeException::class])->pluck('id');

        $this->assertTrue($ids->contains($real->id));
        $this->assertFalse($ids->contains($flaky1->id));
        $this->assertFalse($ids->contains($flaky2->id));
        $this->assertSame(ErrorStatus::Open, $flaky1->fresh()->status);
    }

    public function test_a_resolved_error_reopens_when_the_same_signature_recurs(): void
    {
        $error = $this->repository->findOrCreate(ErrorData::fromThrowable($this->recurringBug('Flaky bug', 1)));
        $this->repository->markAsResolved($error->id);
        $this->assertSame(ErrorStatus::Resolved, $error->fresh()->status);

        $recurred = $this->repository->findOrCreate(ErrorData::fromThrowable($this->recurringBug('Flaky bug', 1)));

        $this->assertSame($error->id, $recurred->id);
        $this->assertSame(ErrorStatus::Open, $recurred->status);
    }

    public function test_a_recurred_error_does_not_redispatch_within_the_cooldown(): void
    {
        $error = $this->repository->findOrCreate(ErrorData::fromThrowable($this->recurringBug('Flaky bug 2', 2)));
        $this->repository->markDispatched($error->id);
        $this->repository->markAsResolved($error->id);
        $this->repository->findOrCreate(ErrorData::fromThrowable($this->recurringBug('Flaky bug 2', 2)));

        $this->assertFalse($this->repository->getOpenUndispatched(10, [], 24)->pluck('id')->contains($error->id));
    }

    public function test_a_recurred_error_redispatches_once_the_cooldown_has_elapsed(): void
    {
        $error = $this->repository->findOrCreate(ErrorData::fromThrowable($this->recurringBug('Flaky bug 3', 3)));
        $this->repository->markDispatched($error->id);
        $error->update(['claude_dispatched_at' => now()->subHours(25)]);
        $this->repository->markAsResolved($error->id);
        $this->repository->findOrCreate(ErrorData::fromThrowable($this->recurringBug('Flaky bug 3', 3)));

        $this->assertTrue($this->repository->getOpenUndispatched(10, [], 24)->pluck('id')->contains($error->id));
    }

    public function test_without_a_cooldown_a_dispatched_error_never_redispatches(): void
    {
        $error = $this->repository->findOrCreate(ErrorData::fromThrowable($this->recurringBug('Flaky bug 4', 4)));
        $this->repository->markDispatched($error->id);
        $this->repository->markAsResolved($error->id);
        $this->repository->findOrCreate(ErrorData::fromThrowable($this->recurringBug('Flaky bug 4', 4)));

        $this->assertFalse($this->repository->getOpenUndispatched(10)->pluck('id')->contains($error->id));
    }

    public function test_marking_an_error_dispatched_sets_the_timestamp(): void
    {
        $error = $this->repository->findOrCreate(ErrorData::fromThrowable(new RuntimeException('Some failure')));
        $this->assertNull($error->claude_dispatched_at);

        $this->assertTrue($this->repository->markDispatched($error->id));

        $this->assertNotNull($error->fresh()->claude_dispatched_at);
    }

    public function test_unknown_ids_are_reported_as_not_updated(): void
    {
        $this->assertFalse($this->repository->markAsResolved(999999));
        $this->assertFalse($this->repository->markDispatched(999999));
        $this->assertNull($this->repository->findById(999999));
    }

    public function test_the_aggregated_list_starts_with_the_newest_error_and_counts_subscriptions(): void
    {
        $old = $this->repository->findOrCreate(ErrorData::fromThrowable(new RuntimeException('old')));
        $new = $this->repository->findOrCreate(ErrorData::fromThrowable(new LogicException('new')));
        $new->subscriptions()->create(['user_id' => null, 'email' => 'a@example.com', 'locale' => 'hu']);

        $list = $this->repository->paginateAggregated(50);

        $this->assertSame([$new->id, $old->id], $list->pluck('id')->all());
        $this->assertSame(1, $list->first()->subscriptions_count);
    }
}
