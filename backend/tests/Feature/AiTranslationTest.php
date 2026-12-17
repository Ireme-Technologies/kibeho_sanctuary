<?php

namespace Tests\Feature;

use App\Models\ContentChange;
use App\Models\NewsPost;
use App\Models\PageSection;
use App\Models\Setting;
use App\Models\User;
use App\Services\AiTranslator;
use App\Support\Locale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiTranslationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::updateOrCreate(['key' => 'i18n'], ['value' => [
            'defaultLocale' => 'en',
            'languages' => [
                ['code' => 'en', 'public' => true],
                ['code' => 'de', 'public' => true],
                ['code' => 'pl', 'public' => false],
            ],
            'strings' => ['nav.events' => ['de' => 'Veranstaltungen'], 'only.german' => ['de' => 'Nur Deutsch']],
        ]]);
        Locale::forgetCache();

        // No network in tests: the fake marks each text with its language.
        $this->app->bind(AiTranslator::class, fn () => new class extends AiTranslator
        {
            protected function translate(array $texts, string $locale): array
            {
                return array_map(fn ($text) => str_replace('Feast', "Feast[{$locale}]", $text), $texts);
            }
        });
    }

    private function as(string $role, array $extra = []): User
    {
        $user = User::create(['name' => ucfirst($role), 'email' => $role.uniqid().'@example.org', 'password' => 'long-test-password', 'role' => $role] + $extra);
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    public function test_ai_draft_waits_for_review_and_keeps_html(): void
    {
        $post = NewsPost::create(['slug' => 'feast', 'title' => 'Feast', 'body' => '<p>The <strong>Feast</strong></p>', 'category' => 'News', 'is_published' => true]);

        $this->as('translator', ['locales' => ['de']]);
        $this->postJson('/api/translation-status/ai-draft', ['type' => 'news', 'id' => (string) $post->id, 'locale' => 'pl'])->assertForbidden();
        $this->postJson('/api/translation-status/ai-draft', ['type' => 'news', 'id' => (string) $post->id, 'locale' => 'de'])->assertCreated();

        $change = ContentChange::query()->open()->sole();
        $this->assertSame('translation', $change->type);
        $this->assertStringEndsWith('(AI draft)', $change->author_name);
        $this->assertSame(['title' => 'Feast[de]', 'body' => '<p>The <strong>Feast[de]</strong></p>'], $change->payload['de']);
        $this->assertNull($post->fresh()->translations, 'Nothing is published before review.');

        $this->as('publisher');
        $item = collect($this->getJson('/api/translation-status')->json('items'))->firstWhere('id', (string) $post->id);
        $this->assertSame(['de'], $item['waiting']);
        $this->postJson("/api/content-changes/{$change->id}/approve")->assertOk();
        $this->assertSame('Feast[de]', $post->fresh()->translations['de']['title']);
    }

    public function test_page_draft_translates_words_but_not_links(): void
    {
        PageSection::create(['key' => 'shrine.welcome', 'label' => 'Welcome', 'content' => [
            'title' => 'Feast day',
            'heroImage' => '/storage/hero.jpg',
            'cta' => ['primary' => ['path' => '/pilgrimage/plan', 'label' => 'Plan the Feast']],
            'links' => [['href' => 'https://example.org', 'label' => 'Feast calendar']],
        ]]);

        $this->as('publisher');
        $this->postJson('/api/translation-status/ai-draft', ['type' => 'pages', 'id' => 'shrine.welcome', 'locale' => 'de'])->assertCreated();

        $content = ContentChange::query()->open()->sole()->payload['de']['content'];
        $this->assertSame('Feast[de] day', $content['title']);
        $this->assertSame('/storage/hero.jpg', $content['heroImage']);
        $this->assertSame('/pilgrimage/plan', $content['cta']['primary']['path']);
        $this->assertSame('Plan the Feast[de]', $content['cta']['primary']['label']);
        $this->assertSame(['href' => 'https://example.org', 'label' => 'Feast[de] calendar'], $content['links'][0]);
    }

    public function test_a_language_goes_public_only_when_finished(): void
    {
        $post = NewsPost::create(['slug' => 'feast', 'title' => 'Feast', 'body' => '<p>Feast</p>', 'category' => 'News', 'is_published' => true]);
        $this->as('super_admin');

        $this->putJson('/api/i18n', ['publicLocales' => ['en', 'de', 'pl']])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Polish cannot be shown on the public site yet'));

        // A hidden language still shows on the status screen so it can be finished.
        $this->assertContains('pl', $this->getJson('/api/translation-status')->json('locales'));

        // Finish everything: the post, and the content the migrations created.
        $post->update(['translations' => ['pl' => ['title' => 'Uroczystość', 'body' => '<p>Uroczystość</p>']]]);
        foreach ($this->getJson('/api/translation-status')->json('items') as $item) {
            if ($item['status']['pl'] !== 'ok') {
                $record = \App\Support\ContentTypes::find($item['type'], $item['id']);
                $record->update(['translations' => ['pl' => app(AiTranslator::class)->draft($item['type'], $record, 'pl')]]);
            }
        }
        $this->putJson('/api/i18n', ['publicLocales' => ['en', 'de', 'pl']])->assertOk();

        // Taking a language off the site is always allowed.
        $this->putJson('/api/i18n', ['publicLocales' => ['en']])->assertOk();
        $this->assertSame(['en'], Locale::publicCodes());
    }

    public function test_english_never_falls_back_to_another_language(): void
    {
        $strings = $this->getJson('/api/i18n?locale=en')->json('strings');

        $this->assertSame('Events', $strings['nav.events'], 'Seeded English fills the gap.');
        $this->assertArrayNotHasKey('only.german', $strings);
        $this->assertSame('Veranstaltungen', $this->getJson('/api/i18n?locale=de')->json('strings')['nav.events']);
    }

    public function test_glossary_is_publisher_only(): void
    {
        $this->as('translator', ['locales' => ['de']]);
        $this->putJson('/api/translation-glossary', ['text' => 'Shrine = Heiligtum'])->assertForbidden();
        $this->as('publisher');
        $this->putJson('/api/translation-glossary', ['text' => 'Shrine = Heiligtum'])->assertOk()->assertJson(['text' => 'Shrine = Heiligtum']);
        $this->assertSame('Shrine = Heiligtum', AiTranslator::glossary());
    }
}
