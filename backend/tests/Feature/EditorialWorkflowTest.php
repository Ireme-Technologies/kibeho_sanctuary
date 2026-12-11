<?php

namespace Tests\Feature;

use App\Models\ContentChange;
use App\Models\Media;
use App\Models\NewsPost;
use App\Models\PageSection;
use App\Models\PilgrimEnquiry;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visionary;
use App\Services\SiteBackupService;
use App\Services\TranslationTracker;
use App\Support\Locale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EditorialWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::updateOrCreate(['key' => 'i18n'], ['value' => [
            'defaultLocale' => 'en',
            'languages' => array_map(fn ($c) => ['code' => $c, 'public' => true], ['en', 'rw', 'fr', 'de']),
            'strings' => [],
        ]]);
        Locale::forgetCache();
    }

    private function as(string $role, array $extra = []): User
    {
        $user = User::create(['name' => ucfirst($role), 'email' => $role.uniqid().'@example.org', 'password' => 'long-test-password', 'role' => $role] + $extra);
        $this->switchTo($user);

        return $user;
    }

    private function switchTo(User $user): void
    {
        $this->guest();
        $this->actingAs($user, 'web');
    }

    private function guest(): void
    {
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();
    }

    private function live(): NewsPost
    {
        return NewsPost::create(['slug' => 'feast', 'title' => 'Feast', 'body' => '<p>Old</p>', 'category' => 'News', 'is_published' => true]);
    }

    public function test_editors_new_article_is_hidden_until_a_publisher_approves(): void
    {
        $this->as('editor');
        $id = $this->postJson('/api/news', ['title' => 'New', 'category' => 'News', 'is_published' => true])
            ->assertStatus(202)->assertHeader('X-Review', 'pending')->json('id');
        $this->putJson("/api/news/$id", ['title' => 'New, better', 'is_published' => true])->assertStatus(202);
        $this->assertFalse(NewsPost::find($id)->is_published);
        $this->assertSame(1, ContentChange::count());
        $change = ContentChange::first();
        $this->postJson("/api/content-changes/{$change->id}/approve")->assertForbidden();

        $this->as('publisher');
        $this->getJson('/api/content-changes')->assertOk()->assertJsonCount(1);
        $this->postJson("/api/content-changes/{$change->id}/approve")->assertOk();
        $this->assertTrue(NewsPost::find($id)->is_published);
        $this->assertNotNull(NewsPost::find($id)->published_at);

        $this->guest();
        $this->getJson('/api/news')->assertJsonCount(1)->assertJsonPath('0.title', 'New, better');
    }

    public function test_editors_change_to_live_item_waits_and_only_the_editor_previews_it(): void
    {
        $post = $this->live();
        $editor = $this->as('editor');
        $this->putJson("/api/news/{$post->id}", ['title' => 'Edited', 'body' => '<p>New</p>', 'is_published' => true])->assertStatus(202);
        $this->assertSame('Feast', $post->fresh()->title);
        $this->getJson('/api/news')->assertJsonPath('0.title', 'Edited');
        $this->assertSame('Feast', $post->fresh()->title);
        $this->putJson("/api/news/{$post->id}", ['title' => ''])->assertStatus(422);

        $this->as('editor');
        $this->putJson("/api/news/{$post->id}", ['title' => 'Other'])->assertStatus(409);

        $this->guest();
        $this->getJson('/api/news')->assertJsonPath('0.title', 'Feast');

        $this->as('publisher');
        $change = ContentChange::first();
        $this->assertContains('title', array_column($this->getJson('/api/content-changes')->json('0.diff'), 'field'));
        $this->postJson("/api/content-changes/{$change->id}/return", ['comment' => 'Fix date'])->assertOk();
        $this->postJson("/api/content-changes/{$change->id}/approve")->assertStatus(422);

        $this->switchTo($editor);
        $this->putJson("/api/news/{$post->id}", ['title' => 'Edited again', 'body' => '<p>New</p>', 'is_published' => true])->assertStatus(202);
        $this->as('super_admin');
        $this->postJson("/api/content-changes/{$change->id}/approve")->assertOk();
        $this->assertSame('Edited again', $post->fresh()->title);

        $this->postJson("/api/content-changes/{$change->id}/restore")->assertOk();
        $this->assertSame('Feast', $post->fresh()->title);
    }

    public function test_approving_over_a_newer_edit_asks_first(): void
    {
        $post = $this->live();
        $this->as('editor');
        $this->putJson("/api/news/{$post->id}", ['title' => 'Editor', 'is_published' => true])->assertStatus(202);
        $this->as('publisher');
        $this->putJson("/api/news/{$post->id}", ['title' => 'Publisher', 'is_published' => true])->assertOk();
        $id = ContentChange::query()->open()->value('id');
        $this->postJson("/api/content-changes/$id/approve")->assertStatus(409)->assertJsonPath('conflict', true);
        $this->assertSame('Publisher', $post->fresh()->title);
        $this->postJson("/api/content-changes/$id/approve", ['force' => true])->assertOk();
        $this->assertSame('Editor', $post->fresh()->title);
    }

    public function test_delete_waits_for_approval_and_can_be_undone(): void
    {
        $post = $this->live();
        $this->as('editor');
        $this->deleteJson("/api/news/{$post->id}")->assertStatus(202);
        $this->assertNotNull($post->fresh());
        $this->as('publisher');
        $change = ContentChange::first();
        $this->postJson("/api/content-changes/{$change->id}/approve")->assertOk();
        $this->assertNull($post->fresh());
        $this->postJson("/api/content-changes/{$change->id}/restore")->assertOk();
        $this->assertSame('Feast', $post->fresh()->title);
    }

    public function test_pages_wait_for_approval(): void
    {
        PageSection::create(['key' => 'shrine.history', 'label' => 'History', 'content' => ['title' => 'Old']]);
        $this->as('editor');
        $this->putJson('/api/pages/shrine.history', ['label' => 'History', 'content' => ['title' => 'New']])->assertStatus(202);
        $this->assertSame('Old', PageSection::first()->content['title']);
        $this->getJson('/api/pages/shrine.history')->assertJsonPath('content.title', 'New');
        $this->as('publisher');
        $this->postJson('/api/content-changes/'.ContentChange::first()->id.'/approve')->assertOk();
        $this->assertSame('New', PageSection::first()->content['title']);
    }

    public function test_translators_can_only_change_their_own_languages(): void
    {
        $post = $this->live();
        $post->update(['translations' => ['fr' => ['title' => 'Fête']]]);
        $this->as('translator', ['locales' => ['de']]);
        $this->putJson("/api/news/{$post->id}", ['title' => 'Hijacked', 'translations' => ['fr' => ['title' => 'Non']]])->assertStatus(422);
        $this->putJson("/api/news/{$post->id}", ['title' => 'Hijacked', 'translations' => ['fr' => ['title' => 'Non'], 'de' => ['title' => 'Fest']]])->assertStatus(202);
        $this->postJson('/api/news', ['title' => 'X'])->assertForbidden();
        $this->deleteJson("/api/news/{$post->id}")->assertForbidden();
        $this->as('publisher');
        $this->postJson('/api/content-changes/'.ContentChange::first()->id.'/approve')->assertOk();
        $post->refresh();
        $this->assertSame('Feast', $post->title);
        $this->assertSame('Fête', $post->translations['fr']['title']);
        $this->assertSame('Fest', $post->translations['de']['title']);
    }

    public function test_changed_source_text_flags_translations(): void
    {
        $post = NewsPost::create(['slug' => 'a', 'title' => 'Feast', 'body' => 'B', 'is_published' => true, 'translations' => ['de' => ['title' => 'Fest']]]);
        $status = fn () => collect(app(TranslationTracker::class)->report()['items'])->firstWhere('type', 'news')['status'];
        $this->assertSame(['rw' => 'missing', 'fr' => 'missing', 'de' => 'ok'], $status());
        $post->update(['body' => 'Not translated, so irrelevant']);
        $this->assertSame('ok', $status()['de']);
        $post->update(['title' => 'Great feast']);
        $this->assertSame('outdated', $status()['de']);

        $this->as('translator', ['locales' => ['fr']]);
        $this->postJson('/api/translation-status/confirm', ['type' => 'news', 'id' => (string) $post->id, 'locale' => 'de'])->assertForbidden();
        $this->as('translator', ['locales' => ['de']]);
        $this->postJson('/api/translation-status/confirm', ['type' => 'news', 'id' => (string) $post->id, 'locale' => 'de'])->assertOk();
        $this->assertSame('ok', $status()['de']);
        $post->update(['title' => 'Other', 'translations' => ['de' => ['title' => 'Anderes']]]);
        $this->assertSame('ok', $status()['de']);
    }

    public function test_role_boundaries(): void
    {
        $matrix = [
            'publisher' => ['/api/settings' => 403, '/api/users' => 403, '/api/form-routing' => 403],
            'editor' => ['/api/settings' => 403, '/api/pilgrim-enquiries' => 403, '/api/backup/export' => 403],
            'translator' => ['/api/pilgrim-enquiries' => 403, '/api/settings' => 403],
            'media_manager' => ['/api/media' => 200, '/api/pilgrim-enquiries' => 403, '/api/content-changes' => 403],
            'pilgrim_office' => ['/api/pilgrim-enquiries' => 200, '/api/media' => 403, '/api/content-changes' => 403],
        ];
        foreach ($matrix as $role => $paths) {
            $this->as($role);
            foreach ($paths as $path => $code) {
                $response = $path === '/api/settings' ? $this->putJson($path, ['settings' => ['offerings' => []]]) : $this->getJson($path);
                $this->assertSame($code, $response->status(), "$role $path");
            }
        }
        $this->as('pilgrim_office');
        $this->postJson('/api/news', ['title' => 'X'])->assertForbidden();
        $this->as('client');
        NewsPost::create(['slug' => 'd', 'title' => 'Draft', 'is_published' => false]);
        $this->getJson('/api/news')->assertJsonCount(0);
        $this->getJson('/api/content-changes')->assertForbidden();
    }

    public function test_forms_are_routed_referenced_and_spam_is_dropped(): void
    {
        Mail::fake();
        $this->mock(\App\Services\EmailValidator::class)->shouldReceive('assertDeliverable');
        $this->as('super_admin');
        $this->putJson('/api/form-routing', ['routing' => ['mass' => 'masses@example.org', 'prayer' => null]])->assertOk();
        $this->guest();
        $this->getJson('/api/settings')->assertOk()->assertJsonMissing(['mass' => 'masses@example.org']);
        $this->getJson('/api/settings/enquiry_routing')->assertNotFound();

        $form = ['name' => 'A', 'email' => 'a@example.org', 'message' => 'Hi', 'enquiry_type' => 'mass', 'channel' => 'email'];
        $this->postJson('/api/pilgrim-enquiries', $form)->assertCreated()->assertJsonPath('reference', 'KIB-000001');
        Mail::assertSent(\App\Mail\EnquiryAdminAlert::class, fn ($mail) => $mail->hasTo('masses@example.org'));
        $this->postJson('/api/pilgrim-enquiries', $form + ['fax_number' => 'bot'])->assertCreated();
        $this->assertSame(1, PilgrimEnquiry::count());
        $this->assertStringContainsString('KIB-000001', view('emails.enquiry-thank-you', ['enquiry' => PilgrimEnquiry::first()])->render());
    }

    public function test_restricted_photos_leave_the_public_gallery(): void
    {
        $media = Media::create(['disk' => 'public', 'path' => 'a.jpg', 'url' => '/a.jpg', 'original_name' => 'a', 'show_in_gallery' => true]);
        $this->as('media_manager');
        $this->putJson("/api/media/{$media->id}", ['photographer' => 'J', 'tags' => ['1981'], 'taken_on' => '1981-11-28', 'usage_rights' => 'restricted'])
            ->assertOk()->assertJsonPath('taken_on', '1981-11-28')->assertJsonPath('show_in_gallery', false);
    }

    public function test_every_table_with_site_data_is_backed_up(): void
    {
        $skip = ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'password_reset_tokens', 'personal_access_tokens', 'sqlite_sequence'];
        $tables = array_map(fn ($row) => $row->name, \DB::select("select name from sqlite_master where type='table'"));
        $this->assertSame([], array_values(array_diff($tables, $skip, SiteBackupService::TABLES)));
    }
}
