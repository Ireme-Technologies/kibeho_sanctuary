<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\NewsPost;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_staff_see_only_published_items_on_public_pages(): void
    {
        NewsPost::create(['slug' => 'live', 'title' => 'Live', 'body' => '<p>x</p>', 'published_at' => now(), 'is_published' => true]);
        NewsPost::create(['slug' => 'hidden', 'title' => 'Hidden', 'body' => '<p>x</p>', 'published_at' => now(), 'is_published' => false]);
        Video::create(['slug' => 'hidden-video', 'title' => 'Hidden video', 'youtube_url' => 'https://youtu.be/abc', 'is_published' => false]);
        Announcement::create(['slug' => 'hidden-notice', 'title' => 'Hidden notice', 'is_published' => false]);

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.org', 'password' => 'long-test-password', 'role' => 'super_admin']);
        $this->actingAs($admin, 'web');

        // Public pages, while signed in.
        $this->assertSame(['live'], collect($this->getJson('/api/news')->json())->pluck('slug')->all());
        $this->getJson('/api/news/hidden')->assertNotFound();
        $this->assertSame([], $this->getJson('/api/videos')->json());
        $this->getJson('/api/announcements/hidden-notice')->assertNotFound();

        // Admin screens still list everything.
        $admin = ['X-Admin-View' => '1'];
        $this->assertCount(2, $this->getJson('/api/news', $admin)->json());
        $this->getJson('/api/news/hidden', $admin)->assertOk();
        $this->assertCount(1, $this->getJson('/api/videos', $admin)->json());
        $this->getJson('/api/announcements/hidden-notice', $admin)->assertOk();
    }

    public function test_visitors_cannot_ask_for_unpublished_items(): void
    {
        NewsPost::create(['slug' => 'hidden', 'title' => 'Hidden', 'body' => '<p>x</p>', 'published_at' => now(), 'is_published' => false]);

        $this->getJson('/api/news/hidden', ['X-Admin-View' => '1'])->assertNotFound();
        $this->assertSame([], $this->getJson('/api/news', ['X-Admin-View' => '1'])->json());
    }
}
