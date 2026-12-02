<?php

namespace Tests\Feature;

use App\Enums\ErrorStatus;
use App\Models\ErrorSubscription;
use App\Models\LoggedEvent;
use App\Models\ReportedError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A hibasorok napi takarítása (model:prune, ReportedError/LoggedEvent::prunable()) - a
 * lezárt és a régóta nem látott figyelmeztetés-sorok törlődnek, a nyitott hibák nem.
 */
class ErrorReportingPruningTest extends TestCase
{
    use RefreshDatabase;

    private function reportedError(string $signature, ErrorStatus $status, int $daysAgo): ReportedError
    {
        $error = ReportedError::create(['signature' => $signature, 'exception_class' => 'RuntimeException', 'message' => 'm', 'file' => 'f.php', 'line' => 1, 'status' => $status]);
        $error->forceFill(['updated_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $error;
    }

    private function loggedEvent(string $signature, string $level, ErrorStatus $status, int $daysAgo): LoggedEvent
    {
        $event = LoggedEvent::create(['signature' => $signature, 'origin' => 'console', 'level' => $level, 'message' => 'm', 'status' => $status]);
        $event->forceFill(['updated_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $event;
    }

    public function test_old_resolved_errors_are_pruned_with_their_subscriptions(): void
    {
        config(['error-reporter.prune_after_days' => 90]);
        $oldResolved = $this->reportedError('old-resolved', ErrorStatus::Resolved, 91);
        $subscription = ErrorSubscription::create(['reported_error_id' => $oldResolved->id, 'user_id' => null, 'email' => 'a@example.com', 'locale' => 'hu']);
        $recentResolved = $this->reportedError('recent-resolved', ErrorStatus::Resolved, 10);
        $oldOpen = $this->reportedError('old-open', ErrorStatus::Open, 400);

        $this->artisan('model:prune', ['--model' => [ReportedError::class]])->assertSuccessful();

        $this->assertModelMissing($oldResolved);
        $this->assertModelMissing($subscription);
        $this->assertModelExists($recentResolved);
        $this->assertModelExists($oldOpen);
    }

    public function test_old_resolved_events_and_stale_warnings_are_pruned_but_open_errors_stay(): void
    {
        config(['error-reporter.prune_after_days' => 90]);
        $oldResolved = $this->loggedEvent('old-resolved', 'error', ErrorStatus::Resolved, 91);
        $staleWarning = $this->loggedEvent('stale-warning', 'warning', ErrorStatus::Open, 91);
        $recentWarning = $this->loggedEvent('recent-warning', 'warning', ErrorStatus::Open, 10);
        $oldOpenError = $this->loggedEvent('old-open-error', 'critical', ErrorStatus::Open, 400);

        $this->artisan('model:prune', ['--model' => [LoggedEvent::class]])->assertSuccessful();

        $this->assertModelMissing($oldResolved);
        $this->assertModelMissing($staleWarning);
        $this->assertModelExists($recentWarning);
        $this->assertModelExists($oldOpenError);
    }
}
