<?php

namespace Tests\Feature;

use App\Models\PastoralTeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PastoralTeamTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::create(['name' => 'Admin', 'email' => 'admin'.uniqid().'@example.org', 'password' => 'long-test-password', 'role' => 'super_admin']);
        $this->actingAs($user, 'web');

        return $user;
    }

    public function test_full_team_crud_and_ordering(): void
    {
        $this->admin();
        PastoralTeamMember::query()->delete();

        $a = $this->postJson('/api/pastoral-team', ['name' => 'Fr. John Doe', 'role' => 'Chaplain'])->assertCreated()->json();
        $b = $this->postJson('/api/pastoral-team', ['name' => 'Fr. John Doe', 'role' => 'Assistant'])->assertCreated()->json();
        $this->assertNotSame($a['slug'], $b['slug'], 'Same name must still save with its own link');

        $this->putJson("/api/pastoral-team/{$a['id']}", ['name' => 'Fr. John Doe', 'role' => 'Rector', 'photo' => '/storage/p.jpg'])
            ->assertOk()->assertJsonPath('role', 'Rector');

        // Hide without resending the whole form
        $this->putJson("/api/pastoral-team/{$b['id']}", ['is_published' => false])->assertOk()->assertJsonPath('isPublished', false);

        $this->putJson('/api/pastoral-team/reorder', ['ids' => [$b['id'], $a['id']]])->assertOk();
        $this->assertSame([$b['id'], $a['id']], collect($this->getJson('/api/pastoral-team')->json())->pluck('id')->all());

        $this->deleteJson("/api/pastoral-team/{$b['id']}")->assertOk();
        $this->assertDatabaseMissing('pastoral_team_members', ['id' => $b['id']]);
    }

    public function test_visitors_only_see_published_members(): void
    {
        PastoralTeamMember::query()->delete();
        PastoralTeamMember::create(['name' => 'Shown', 'slug' => 'shown', 'is_published' => true, 'sort_order' => 1]);
        PastoralTeamMember::create(['name' => 'Hidden', 'slug' => 'hidden', 'is_published' => false, 'sort_order' => 2]);

        $this->assertSame(['Shown'], collect($this->getJson('/api/pastoral-team')->json())->pluck('name')->all());
        $this->putJson('/api/pastoral-team/reorder', ['ids' => []])->assertUnauthorized();
    }
}
