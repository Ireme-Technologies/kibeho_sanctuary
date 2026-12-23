<?php

namespace Tests\Feature;

use App\Models\NewsPost;
use App\Models\Visionary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShortTextTest extends TestCase
{
    use RefreshDatabase;

    public function test_card_text_is_made_from_the_main_text_in_each_language(): void
    {
        $long = '<p>'.str_repeat('Pilgrims gather at Kibeho for prayer and the Rosary of the Seven Sorrows. ', 5).'</p>';
        NewsPost::create([
            'slug' => 'gathering',
            'title' => 'Gathering',
            'excerpt' => 'An old summary nobody can edit any more',
            'body' => $long,
            'published_at' => now(),
            'is_published' => true,
            'translations' => ['fr' => ['body' => '<p>Les pèlerins se rassemblent à Kibeho.</p>', 'excerpt' => 'Ancien résumé']],
        ]);

        $en = $this->getJson('/api/news/gathering')->assertOk()->json('excerpt');
        $this->assertStringStartsWith('Pilgrims gather at Kibeho', $en);
        $this->assertStringEndsWith('…', $en);
        $this->assertLessThanOrEqual(161, mb_strlen($en));

        $this->getJson('/api/news/gathering?locale=fr')->assertJsonPath('excerpt', 'Les pèlerins se rassemblent à Kibeho.');
    }

    public function test_items_with_only_a_short_text_keep_it_in_the_main_text(): void
    {
        $v = Visionary::create([
            'slug' => 'alphonsine',
            'name' => 'Alphonsine',
            'summary' => "First visionary.\n\nShe saw Our Lady in 1981 & spoke of prayer.",
            'description' => null,
            'is_published' => true,
            'translations' => ['fr' => ['summary' => 'Première voyante.']],
        ]);

        (require database_path('migrations/2026_12_23_200000_move_short_texts_into_main_text.php'))->up();

        $v->refresh();
        $this->assertSame('<p>First visionary.</p><p>She saw Our Lady in 1981 &amp; spoke of prayer.</p>', $v->description);
        $this->assertSame('<p>Première voyante.</p>', $v->translations['fr']['description']);
        $this->getJson('/api/visionaries/alphonsine')
            ->assertJsonPath('summary', 'First visionary. She saw Our Lady in 1981 & spoke of prayer.');
    }
}
