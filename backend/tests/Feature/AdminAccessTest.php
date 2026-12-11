<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Own in-memory database, so a test run can never touch real data.
        config([
            'database.default' => 'admin_test',
            'database.connections.admin_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'admin.master_email' => 'master@example.org',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->json('locales')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    private function user(string $email, string $role): User
    {
        return User::create(['name' => 'Test', 'email' => $email, 'password' => 'long-test-password', 'role' => $role]);
    }

    public function test_strangers_cannot_register_as_admin(): void
    {
        config(['admin.registration_open' => true]); // a leftover .env value must not reopen it

        $response = $this->postJson('/api/admin/register', [
            'name' => 'Stranger', 'email' => 'x@iremetech.com',
            'password' => 'long-test-password', 'password_confirmation' => 'long-test-password',
        ]);

        $this->assertContains($response->status(), [404, 405]);
        $this->assertSame(0, User::count());
    }

    public function test_email_address_alone_grants_nothing(): void
    {
        foreach (['x@iremetech.com', 'master@example.org'] as $email) {
            $client = $this->user($email, 'client');
            $this->assertFalse($client->isMasterAdmin());
            $this->assertFalse($client->isSuperAdmin());
            $this->actingAs($client)->getJson('/api/users')->assertForbidden();
        }
    }

    public function test_only_super_admins_manage_users(): void
    {
        $this->actingAs($this->user('e@iremetech.com', 'editor'))->getJson('/api/users')->assertForbidden();

        $admin = $this->user('rector@example.org', 'super_admin');
        $this->actingAs($admin)->getJson('/api/users')->assertOk();
        $this->postJson('/api/users', ['name' => 'New', 'email' => 'new@example.org', 'password' => 'long-test-password'])
            ->assertCreated()->assertJsonPath('role', 'editor');
        $this->putJson('/api/users/'.$admin->id, ['role' => 'editor'])->assertStatus(422);
        $this->putJson('/api/users/'.$admin->id, ['name' => 'Rector', 'role' => 'super_admin'])->assertOk();
    }

    public function test_login_works_and_is_rate_limited(): void
    {
        $this->user('a@example.org', 'super_admin');
        $this->postJson('/api/login', ['email' => 'a@example.org', 'password' => 'long-test-password'])->assertOk();
        Auth::guard('web')->logout();

        for ($i = 0; $i < 9; $i++) {
            $this->postJson('/api/login', ['email' => 'a@example.org', 'password' => 'wrong'])->assertStatus(422);
        }
        $this->postJson('/api/login', ['email' => 'a@example.org', 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_password_command_changes_password_and_sessions(): void
    {
        $user = $this->user('a@example.org', 'super_admin');
        Schema::create('sessions', fn (Blueprint $table) => $table->string('id'));
        config(['session.driver' => 'database']);
        \DB::table('sessions')->insert(['id' => 'intruder']);

        $this->artisan('admin:password', ['email' => 'a@example.org'])
            ->expectsQuestion('New password (at least 12 characters)', 'another-long-password')
            ->expectsQuestion('Repeat the new password', 'another-long-password')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('another-long-password', $user->fresh()->password));
        $this->assertSame(0, \DB::table('sessions')->count());
        $this->artisan('admin:users')->assertSuccessful();
    }
}
