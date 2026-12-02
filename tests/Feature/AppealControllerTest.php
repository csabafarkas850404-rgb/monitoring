<?php

namespace Tests\Feature;

use App\Enums\AppealStatus;
use App\Enums\ReportReason;
use App\Models\User;
use App\Models\UserReport;
use App\Models\UserReportAppeal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppealControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->post(route('appeal.store'), ['message' => 'Kérem a felülvizsgálatot'])
            ->assertRedirect(route('login'));
    }

    public function test_a_suspended_user_can_submit_an_appeal_for_the_suspending_report(): void
    {
        [$user, $report] = $this->suspendedUser();

        $this->actingAs($user)->from(route('appeal.show'))
            ->post(route('appeal.store'), ['message' => 'Szerintem tévedés történt.'])
            ->assertRedirect(route('appeal.show'))
            ->assertSessionHas('success', __('appeal.submitted'));

        $appeal = UserReportAppeal::sole();
        $this->assertSame($user->id, $appeal->user_id);
        $this->assertSame($report->id, $appeal->user_report_id);
        $this->assertSame('Szerintem tévedés történt.', $appeal->message);
        $this->assertSame(AppealStatus::Pending, $appeal->status);
    }

    public function test_a_user_who_is_not_suspended_cannot_submit_an_appeal(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('appeal.store'), ['message' => 'Nincs is felfüggesztésem.'])
            ->assertForbidden();

        $this->assertDatabaseCount('user_report_appeals', 0);
    }

    public function test_a_second_appeal_is_rejected_while_one_is_pending(): void
    {
        [$user, $report] = $this->suspendedUser();
        UserReportAppeal::create(['user_id' => $user->id, 'user_report_id' => $report->id, 'message' => 'Első']);

        $this->actingAs($user)->post(route('appeal.store'), ['message' => 'Második'])
            ->assertSessionHas('error', __('appeal.already_pending'));

        $this->assertDatabaseCount('user_report_appeals', 1);
    }

    public function test_the_message_is_required_and_limited_to_2000_characters(): void
    {
        [$user] = $this->suspendedUser();

        $this->actingAs($user)->post(route('appeal.store'), ['message' => ''])->assertSessionHasErrors('message');
        $this->actingAs($user)->post(route('appeal.store'), ['message' => str_repeat('a', 2001)])->assertSessionHasErrors('message');

        $this->assertDatabaseCount('user_report_appeals', 0);
    }

    public function test_the_page_shows_the_pending_appeal_instead_of_the_form(): void
    {
        [$user, $report] = $this->suspendedUser();
        UserReportAppeal::create(['user_id' => $user->id, 'user_report_id' => $report->id, 'message' => 'Függőben lévő fellebbezés szövege']);

        $this->actingAs($user)->get(route('appeal.show'))
            ->assertSee('Függőben lévő fellebbezés szövege')
            ->assertDontSee('name="message"', false);
    }

    /**
     * @return array{User, UserReport}
     */
    private function suspendedUser(): array
    {
        $user = User::factory()->create();
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => $user->id,
            'reason' => ReportReason::Spam,
        ]);
        $user->forceFill(['suspended_at' => now(), 'suspended_by_report_id' => $report->id])->save();

        return [$user, $report];
    }
}
