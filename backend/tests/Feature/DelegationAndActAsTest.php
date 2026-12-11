<?php

namespace Tests\Feature;

use App\Models\ContentChange;
use App\Models\NewsPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DelegationAndActAsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.uniqid().'@example.org', 'password' => 'long-test-password', 'role' => $role]);
    }

    private function signIn(User $user): void
    {
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');
    }

    public function test_publisher_names_a_deputy_who_can_approve_until_the_date(): void
    {
        $publisher = $this->user('publisher');
        $editor = $this->user('editor');
        $deputy = $this->user('pilgrim_office');

        $this->signIn($editor);
        $this->postJson('/api/news', ['title' => 'Feast', 'body' => '<p>x</p>', 'category' => 'News'])->assertStatus(202);
        $change = ContentChange::query()->where('status', 'pending')->firstOrFail();

        $this->signIn($deputy);
        $this->postJson("/api/content-changes/{$change->id}/approve")->assertForbidden();

        $this->signIn($publisher);
        $this->postJson('/api/deputies', ['user_id' => $deputy->id, 'until' => now()->addDays(10)->toDateString()])->assertOk();

        $this->signIn($deputy->fresh());
        $this->postJson('/api/deputies', ['user_id' => $editor->id, 'until' => now()->addDays(5)->toDateString()])->assertForbidden();
        $this->postJson("/api/content-changes/{$change->id}/approve")->assertOk();
        $this->assertTrue(NewsPost::query()->firstOrFail()->is_published);

        $deputy->update(['approver_until' => now()->subDay()]);
        $this->assertFalse($deputy->fresh()->canPublish());
    }

    public function test_editor_cannot_name_deputies(): void
    {
        $this->signIn($this->user('editor'));
        $this->getJson('/api/deputies')->assertForbidden();
    }

    public function test_admin_acts_as_an_editor_with_only_the_editors_rights(): void
    {
        $admin = $this->user('super_admin');
        $editor = $this->user('editor');
        $this->signIn($admin);
        $as = ['X-Act-As' => (string) $editor->id];

        $this->getJson('/api/user', $as)->assertJson(['id' => $editor->id, 'acting_admin_name' => $admin->name]);
        $this->getJson('/api/users', $as)->assertForbidden();
        $this->postJson('/api/news', ['title' => 'Feast', 'body' => '<p>x</p>', 'category' => 'News'], $as)->assertStatus(202);

        $change = ContentChange::query()->where('status', 'pending')->firstOrFail();
        $this->assertSame($editor->id, $change->user_id);
        $this->assertSame('Editor (by Super_admin)', $change->author_name);

        // A new request without the header is the administrator again (tests share guards, so sign in afresh).
        $this->signIn($admin);
        $this->getJson('/api/users')->assertOk();
    }

    public function test_only_admins_can_act_as_and_never_as_another_admin(): void
    {
        $admin = $this->user('super_admin');
        $other = $this->user('super_admin');
        $editor = $this->user('editor');

        $this->signIn($admin);
        $this->getJson('/api/user', ['X-Act-As' => (string) $other->id])->assertJson(['id' => $admin->id, 'acting_admin_name' => null]);

        $this->signIn($editor);
        $this->getJson('/api/user', ['X-Act-As' => (string) $admin->id])->assertJson(['id' => $editor->id]);
    }
}
