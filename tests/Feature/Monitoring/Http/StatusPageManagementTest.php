<?php

namespace Tests\Feature\Monitoring\Http;

use App\Models\Monitor;
use App\Models\StatusPage;
use App\Models\User;
use App\Services\StatusPageData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StatusPageManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ['title' => 'Acme status', 'slug' => 'acme', 'is_public' => '1', ...$overrides];
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $page = StatusPage::factory()->create();

        $this->get(route('status-pages.index'))->assertRedirect(route('login'));
        $this->post(route('status-pages.store'), $this->payload())->assertRedirect(route('login'));
        $this->get(route('status-pages.edit', $page))->assertRedirect(route('login'));
        $this->delete(route('status-pages.destroy', $page))->assertRedirect(route('login'));
    }

    public function test_the_index_lists_only_the_users_pages_with_their_visibility(): void
    {
        $user = User::factory()->create();
        StatusPage::factory()->for($user)->create(['title' => 'Public one', 'slug' => 'public-one']);
        StatusPage::factory()->for($user)->passwordProtected()->create(['title' => 'Locked one', 'slug' => 'locked-one']);
        StatusPage::factory()->for($user)->create(['title' => 'Draft one', 'slug' => 'draft-one', 'is_public' => false]);
        StatusPage::factory()->create(['title' => 'Foreign page']);

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('status-pages.index'))
            ->assertOk()
            ->assertSee('Public one')->assertSee('Password protected')->assertSee('Draft')
            ->assertSee(route('status-page.show', 'public-one'), false)
            ->assertDontSee('Foreign page');
    }

    public function test_the_empty_state_and_create_form_render(): void
    {
        $user = User::factory()->create();
        Monitor::factory()->for($user)->create(['name' => 'Webshop']);

        $this->actingAs($user)->get(route('status-pages.index'))->assertOk()->assertSee(__('monitoring.status_page.empty_title'));
        $this->actingAs($user)->get(route('status-pages.create'))->assertOk()->assertSee('name="slug"', false)->assertSee('Webshop')
            // A jelszómező a közös komponenssel készül: van mutat/elrejt gombja.
            ->assertSee('password-input-wrapper', false)->assertSee('data-password-toggle', false);
    }

    public function test_it_creates_a_page_with_monitors_names_and_order(): void
    {
        $user = User::factory()->create();
        $first = Monitor::factory()->for($user)->create(['name' => 'API']);
        $second = Monitor::factory()->for($user)->create(['name' => 'Website']);
        Monitor::factory()->for($user)->create(['name' => 'Not selected']);

        $this->actingAs($user)->post(route('status-pages.store'), $this->payload([
            'monitors' => [$first->id, $second->id],
            'display_name' => [$first->id => 'Public API', $second->id => ''],
            'sort_order' => [$first->id => 2, $second->id => 1],
        ]))->assertRedirect(route('status-pages.index'))->assertSessionHas('success');

        $page = StatusPage::sole();
        $this->assertSame($user->id, $page->user_id);
        $this->assertTrue($page->is_public);
        $this->assertNull($page->password_hash);
        $this->assertSame(['Website', 'API'], $page->monitors->pluck('name')->all());
        $this->assertSame('Public API', $page->monitors->firstWhere('id', $first->id)->pivot->display_name);
        $this->assertNull($page->monitors->firstWhere('id', $second->id)->pivot->display_name);
    }

    public function test_the_password_is_hashed_and_an_unchecked_switch_makes_the_page_a_draft(): void
    {
        $this->actingAs(User::factory()->create())->post(route('status-pages.store'), $this->payload(['is_public' => '0', 'password' => 'secret-password']));

        $page = StatusPage::sole();
        $this->assertFalse($page->is_public);
        $this->assertNotSame('secret-password', $page->password_hash);
        $this->assertTrue(Hash::check('secret-password', $page->password_hash));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'missing title' => [['title' => ''], 'title'],
            'slug with uppercase' => [['slug' => 'Acme'], 'slug'],
            'slug with spaces' => [['slug' => 'my page'], 'slug'],
            'slug with leading hyphen' => [['slug' => '-acme'], 'slug'],
            'slug too short' => [['slug' => 'ab'], 'slug'],
            'slug with a path' => [['slug' => 'a/b/c'], 'slug'],
            'short password' => [['password' => 'short'], 'password'],
            'monitor of someone else' => [['monitors' => [999999]], 'monitors.0'],
            'display name too long' => [['monitors' => [], 'display_name' => [1 => str_repeat('a', 121)]], 'display_name.1'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_it_rejects_invalid_input(array $overrides, string $field): void
    {
        $this->actingAs(User::factory()->create())->post(route('status-pages.store'), $this->payload($overrides))->assertSessionHasErrors($field);

        $this->assertDatabaseCount('status_pages', 0);
    }

    public function test_a_slug_is_unique_but_the_page_may_keep_its_own(): void
    {
        $user = User::factory()->create();
        $page = StatusPage::factory()->for($user)->create(['slug' => 'acme']);
        StatusPage::factory()->create(['slug' => 'taken']);

        $this->actingAs($user)->post(route('status-pages.store'), $this->payload(['slug' => 'taken']))->assertSessionHasErrors('slug');
        $this->actingAs($user)->patch(route('status-pages.update', $page), $this->payload(['slug' => 'acme', 'title' => 'Renamed']))->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $page->fresh()->title);
    }

    public function test_a_monitor_of_another_user_cannot_be_added(): void
    {
        $foreign = Monitor::factory()->create();

        $this->actingAs(User::factory()->create())->post(route('status-pages.store'), $this->payload(['monitors' => [$foreign->id]]))->assertSessionHasErrors('monitors.0');
    }

    public function test_updating_keeps_replaces_or_removes_the_password(): void
    {
        $user = User::factory()->create();
        $page = StatusPage::factory()->for($user)->passwordProtected('first-password')->create(['slug' => 'acme']);
        $hash = $page->password_hash;

        $this->actingAs($user)->patch(route('status-pages.update', $page), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame($hash, $page->fresh()->password_hash);

        $this->actingAs($user)->patch(route('status-pages.update', $page), $this->payload(['password' => 'second-password']));
        $this->assertTrue(Hash::check('second-password', $page->fresh()->password_hash));

        $this->actingAs($user)->patch(route('status-pages.update', $page), $this->payload(['remove_password' => '1']));
        $this->assertNull($page->fresh()->password_hash);
    }

    public function test_updating_replaces_the_monitor_selection_and_clears_the_public_cache(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->create();
        $page = StatusPage::factory()->for($user)->create(['slug' => 'acme']);
        $page->monitors()->attach($monitor);
        Cache::put(StatusPageData::cacheKey($page), ['stale' => true], 60);

        $this->actingAs($user)->get(route('status-pages.edit', $page))->assertOk()->assertSee('id="monitor-'.$monitor->id.'"', false);
        $this->actingAs($user)->patch(route('status-pages.update', $page), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame([], $page->fresh()->monitors->all());
        $this->assertFalse(Cache::has(StatusPageData::cacheKey($page)));
    }

    public function test_another_users_page_is_forbidden_and_deleting_works_for_the_owner(): void
    {
        $owner = User::factory()->create();
        $page = StatusPage::factory()->for($owner)->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger);
        $this->get(route('status-pages.edit', $page))->assertForbidden();
        $this->patch(route('status-pages.update', $page), $this->payload())->assertForbidden();
        $this->delete(route('status-pages.destroy', $page))->assertForbidden();
        $this->assertModelExists($page);

        $this->actingAs($owner)->delete(route('status-pages.destroy', $page))->assertRedirect(route('status-pages.index'));
        $this->assertModelMissing($page);
    }
}
