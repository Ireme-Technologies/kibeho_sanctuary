<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\SiteEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementsAndStatisticsTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36';

    private function admin(): User
    {
        $user = User::create(['name' => 'Admin', 'email' => 'admin'.uniqid().'@example.org', 'password' => 'long-test-password', 'role' => 'super_admin']);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function guest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_announcement_crud_dates_and_pinning(): void
    {
        $this->admin();
        $a = $this->postJson('/api/announcements', [
            'title' => 'Gahunda ya Noheli 2026',
            'image' => '/storage/announcements/noheli.jpg',
            'file_url' => '/storage/announcements/noheli.pdf',
            'pinned_until' => now()->addDays(10)->toDateString(),
        ])->assertCreated()->assertJsonPath('isPinned', true)->json();
        $this->assertSame('gahunda-ya-noheli-2026', $a['slug']);
        $this->assertSame(today()->toDateString(), $a['publishedAt']);

        $b = $this->postJson('/api/announcements', ['title' => 'Gahunda ya Noheli 2026'])->assertCreated()->json();
        $this->assertSame('gahunda-ya-noheli-2026-2', $b['slug']);
        $this->putJson("/api/announcements/{$b['id']}", ['published_at' => now()->addWeek()->toDateString()])->assertOk();
        $hidden = $this->postJson('/api/announcements', ['title' => 'Draft', 'is_published' => false])->json();

        $this->guest();
        $this->assertSame([$a['id']], collect($this->getJson('/api/announcements')->json())->pluck('id')->all(), 'Future and hidden items wait');
        $this->assertCount(1, $this->getJson('/api/announcements?pinned=1')->json());
        $this->getJson('/api/announcements/'.$b['slug'])->assertNotFound();
        $this->getJson('/api/announcements/draft')->assertNotFound();

        $this->admin();
        $this->deleteJson("/api/announcements/{$hidden['id']}")->assertOk();
        $this->assertDatabaseMissing('announcements', ['id' => $hidden['id']]);
    }

    public function test_link_preview_for_whatsapp_and_redirect(): void
    {
        Announcement::create(['slug' => 'noheli', 'title' => 'Noheli <2026>', 'summary' => '<p>Misa y’igicuku</p>', 'image' => '/storage/a.jpg', 'is_published' => true]);

        $html = $this->get('/s/announcements/noheli?via=whatsapp')->assertOk()->getContent();
        $this->assertStringContainsString('property="og:title" content="Noheli &lt;2026&gt;"', $html);
        $this->assertStringContainsString('property="og:description" content="Misa y’igicuku"', $html);
        $this->assertStringContainsString('/storage/a.jpg"', $html);
        $this->assertStringContainsString('/announcements/noheli?s=whatsapp', $html);

        $this->get('/s/announcements/missing')->assertNotFound();
        $this->get('/s/users/1')->assertNotFound();
    }

    public function test_views_shares_downloads_are_counted_once_and_reported(): void
    {
        $item = Announcement::create(['slug' => 'noheli', 'title' => 'Noheli', 'is_published' => true]);
        $hidden = Announcement::create(['slug' => 'draft', 'title' => 'Draft', 'is_published' => false]);
        $phone = ['User-Agent' => self::PHONE];
        $send = fn (array $body, array $headers = []) => $this->withHeaders($headers ?: $phone)
            ->postJson('/api/track', ['type' => 'announcements', 'id' => (string) $item->id] + $body);

        $send(['action' => 'view', 'source' => 'whatsapp', 'locale' => 'rw'])->assertNoContent();
        $send(['action' => 'view', 'source' => 'whatsapp'])->assertNoContent(); // reload: not counted again
        $send(['action' => 'share', 'channel' => 'whatsapp'])->assertNoContent();
        $send(['action' => 'download'])->assertNoContent();
        $send(['action' => 'view'], ['User-Agent' => 'WhatsApp/2.23 A'])->assertNoContent(); // link preview robot
        $this->withHeaders($phone)->postJson('/api/track', ['type' => 'announcements', 'id' => (string) $hidden->id, 'action' => 'view'])->assertNoContent();
        $this->withHeaders($phone)->postJson('/api/track', ['type' => 'users', 'id' => '1', 'action' => 'view'])->assertUnprocessable();

        $this->assertSame(3, SiteEvent::count());
        $event = SiteEvent::query()->where('action', 'view')->first();
        $this->assertSame(['whatsapp', 'mobile', 'rw'], [$event->source, $event->device, $event->locale]);
        $this->assertSame(16, strlen($event->visitor));

        // Staff browsing their own site are not counted.
        $this->admin();
        $send(['action' => 'download'])->assertNoContent();
        $this->assertSame(3, SiteEvent::count());

        $report = $this->getJson('/api/statistics?days=7')->assertOk()->json();
        $this->assertSame(1, $report['totals']['view']);
        $this->assertSame(1, $report['totals']['share']);
        $this->assertSame(1, $report['totals']['download']);
        $this->assertSame(['whatsapp' => 1], $report['sources']);
        $this->assertSame(['whatsapp' => 1], $report['shareChannels']);
        $this->assertCount(7, $report['daily']);
        $this->assertSame('Noheli', $report['items'][0]['title']);
        $this->assertSame('/announcements/noheli', $report['items'][0]['path']);
        $this->assertSame(1, $report['items'][0]['fromWhatsapp']);
        $this->assertSame(1, $report['items'][0]['whatsappShares']);

        $translator = User::create(['name' => 'T', 'email' => 't@example.org', 'password' => 'long-test-password', 'role' => 'translator']);
        $this->guest();
        $this->actingAs($translator, 'web');
        $this->getJson('/api/statistics')->assertForbidden();
    }

    public function test_an_editors_announcement_waits_for_approval(): void
    {
        $editor = User::create(['name' => 'Ed', 'email' => 'ed@example.org', 'password' => 'long-test-password', 'role' => 'editor']);
        $this->actingAs($editor, 'web');
        $id = $this->postJson('/api/announcements', ['title' => 'Noheli', 'is_published' => true])->assertStatus(202)->json('id');
        $this->assertFalse(Announcement::find($id)->is_published);
        $this->getJson('/api/content-changes/count')->assertJsonPath('waiting', 1);
    }

    public function test_reading_a_poster_only_takes_files_from_this_site(): void
    {
        config(['services.anthropic.key' => null]);
        $this->admin();
        $this->postJson('/api/ai/read-poster', ['url' => 'https://example.org/a.jpg'])->assertUnprocessable();
        $this->postJson('/api/ai/read-poster', ['url' => '/storage/../../.env'])->assertNotFound();

        $file = storage_path('app/public/test-poster-'.uniqid().'.png');
        file_put_contents($file, 'not really a picture');
        try {
            // Without an AI key the admin is told how to set it up.
            $this->postJson('/api/ai/read-poster', ['url' => '/storage/'.basename($file)])->assertStatus(503);
        } finally {
            @unlink($file);
        }
    }
}
