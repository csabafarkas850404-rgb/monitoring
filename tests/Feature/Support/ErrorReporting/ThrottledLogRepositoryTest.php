<?php

namespace Tests\Feature\Support\ErrorReporting;

use App\Models\LoggedEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Egy incidens alatt az azonos warningok nem írják másodpercenként sokszor
 * ugyanazt a logged_events sort - lásd App\Support\ErrorReporting\SignatureWriteThrottle.
 */
class ThrottledLogRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_warnings_within_the_window_write_once_and_the_next_write_adds_the_skipped_count(): void
    {
        config(['logging.db_write_throttle_seconds' => 10]);

        for ($i = 0; $i < 4; $i++) {
            $this->logRepeatedWarning();
        }
        $occurrencesWithinWindow = LoggedEvent::sole()->occurrences;
        $this->travel(11)->seconds();
        $this->logRepeatedWarning();

        $this->assertSame(1, $occurrencesWithinWindow);
        $this->assertSame(5, LoggedEvent::sole()->occurrences);
    }

    /**
     * A signature a hívási helyet (file:line) is tartalmazza, ezért minden
     * előfordulás ugyanerről a sorról jön.
     */
    private function logRepeatedWarning(): void
    {
        Log::warning('Ismétlődő figyelmeztetés egy incidens alatt');
    }
}
