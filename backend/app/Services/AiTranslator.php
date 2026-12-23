<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use App\Models\Setting;
use App\Support\ContentTypes;
use App\Support\Locale;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Drafts a translation of one content item with Claude. The draft is never
 * published directly: the caller sends it to the review queue.
 */
class AiTranslator
{
    /** Text fields per content type (same lists as the admin edit screens). */
    public const FIELDS = [
        'news' => ['title', 'excerpt', 'body'],
        'announcements' => ['title', 'summary', 'body', 'category'],
        'upcoming-pilgrimages' => ['title', 'meta', 'short_description', 'description', 'location'],
        'mass-schedules' => ['day_label', 'title', 'notes'],
        'sacred-places' => ['name', 'short_description', 'description', 'location', 'why_visit'],
        'visionaries' => ['name', 'summary', 'description', 'period_label'],
        'mary-messages' => ['title', 'summary', 'body', 'theme', 'date_context'],
        'official-prayers' => ['title', 'time_label', 'description'],
        'spiritual-books' => ['title', 'author', 'description', 'availability_note'],
        'audio-items' => ['title', 'description'],
        'videos' => ['title', 'description'],
        'facilities' => ['title', 'description', 'category', 'location', 'status'],
        'travel-routes' => ['origin', 'title', 'description'],
        'pilgrimage-services' => ['title', 'description', 'highlights'],
        'activities' => ['title', 'description'],
        'communities' => ['name', 'location', 'description'],
        'pastoral-team' => ['name', 'role', 'bio'],
        'shrine-projects' => ['title', 'description', 'problem', 'solution', 'impact_local', 'impact_global', 'impact_church', 'status', 'phase'],
        'testimonials' => ['title', 'body', 'author_role', 'author_location'],
    ];

    /** Page content keys that hold links, media or settings rather than words. */
    private const NOT_TEXT = [
        'path', 'href', 'url', 'link', 'to', 'src', 'image', 'images', 'heroimage', 'icon', 'slug', 'video', 'videourl',
        'embed', 'type', 'variant', 'layout', 'id', 'key', 'color', 'style', 'email', 'phone', 'tel', 'whatsapp', 'map',
        'lat', 'lng', 'latitude', 'longitude', 'file', 'download', 'poster', 'thumbnail', 'avatar', 'photo', 'logo',
    ];

    private const LANGUAGES = [
        'rw' => 'Kinyarwanda', 'fr' => 'French', 'de' => 'German', 'pl' => 'Polish', 'es' => 'Spanish',
        'it' => 'Italian', 'pt' => 'Portuguese', 'sw' => 'Swahili', 'nl' => 'Dutch', 'en' => 'English',
    ];

    /** Characters of source text per request, so one call stays well inside the time limits. */
    private const CHUNK = 6000;

    public function __construct(private ?Client $client = null)
    {
    }

    public static function configured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public static function glossary(): string
    {
        $value = Setting::query()->where('key', 'translation_glossary')->value('value');

        return is_array($value) ? (string) ($value['text'] ?? '') : '';
    }

    /**
     * The translated pack for $locale, shaped like the record's translations[$locale].
     *
     * @return array<string, mixed>
     */
    public function draft(string $type, Model $record, string $locale): array
    {
        $source = $this->source($type, $record);
        $texts = [];
        $this->collect($source, '', $texts);
        abort_if(! $texts, 422, 'This item has no text to translate.');

        $translated = [];
        foreach ($this->chunks($texts) as $chunk) {
            $translated += $this->translate($chunk, $locale);
        }

        foreach ($texts as $path => $_) {
            abort_unless(isset($translated[$path]), 502, 'The AI draft came back incomplete. Please try again.');
            Arr::set($source, $path, $translated[$path]);
        }

        return $source;
    }

    /** @return array<string, mixed> */
    private function source(string $type, Model $record): array
    {
        if ($type === 'pages') {
            return ['content' => $record->content ?? []];
        }

        $fields = self::FIELDS[$type] ?? [];
        abort_unless($fields, 422, 'This kind of item cannot be translated here.');

        return array_filter(
            Arr::only($record->attributesToArray(), $fields),
            fn ($value) => is_array($value) ? $value !== [] : trim(strip_tags((string) $value)) !== ''
        );
    }

    /** Gather the words to translate, keyed by their dotted path. */
    private function collect(mixed $value, string $path, array &$out): void
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_string($key) && in_array(strtolower($key), self::NOT_TEXT, true)) {
                    continue;
                }
                // Dots in keys would break the path; such keys never hold page words.
                if (is_string($key) && str_contains($key, '.')) {
                    continue;
                }
                $this->collect($item, $path === '' ? (string) $key : "{$path}.{$key}", $out);
            }

            return;
        }

        if (is_string($value) && $this->isWords($value)) {
            $out[$path] = $value;
        }
    }

    private function isWords(string $value): bool
    {
        $text = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $text !== ''
            && preg_match('/\p{L}/u', $text)
            && ! preg_match('#^(https?://|/|\#|mailto:|tel:|www\.)#i', $text)
            && ! preg_match('/^[\w.+-]+@[\w-]+\.[\w.]+$/', $text)
            && ! preg_match('/\.(jpe?g|png|webp|gif|svg|pdf|mp3|mp4)$/i', $text);
    }

    /** @return array<int, array<string, string>> */
    private function chunks(array $texts): array
    {
        $chunks = [];
        $current = [];
        $size = 0;
        foreach ($texts as $path => $text) {
            if ($current && $size + mb_strlen($text) > self::CHUNK) {
                $chunks[] = $current;
                $current = [];
                $size = 0;
            }
            $current[$path] = $text;
            $size += mb_strlen($text);
        }
        if ($current) {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * @param  array<string, string>  $texts
     * @return array<string, string>
     */
    protected function translate(array $texts, string $locale): array
    {
        $language = self::LANGUAGES[$locale] ?? $this->languageLabel($locale);
        $items = [];
        foreach ($texts as $path => $text) {
            $items[] = ['id' => $path, 'text' => $text];
        }

        $system = <<<TXT
        You translate the website of the Shrine of Our Lady of Kibeho (Diocese of Gikongoro, Rwanda), the only Marian apparition site in Africa recognised by the Catholic Church. Readers are pilgrims, parishes and partners.

        Translate each item from English into {$language}.
        - Use the established Catholic vocabulary of {$language} (liturgy, Marian titles, prayers), in a warm, reverent and clear register.
        - Keep every HTML tag and attribute exactly as it is; translate only the visible words.
        - Do not translate proper names of people or places (Kibeho, Gikongoro, Alphonsine Mumureke, Anathalie Mukamazimpaka, Marie Claire Mukangango), nor e-mail addresses, phone numbers, URLs or prices.
        - Keep dates, numbers and line breaks. Translate the meaning, not word for word, and add nothing.
        - Return every item with its id unchanged.
        TXT;

        $glossary = trim(self::glossary());
        if ($glossary !== '') {
            $system .= "\n\nThe Shrine's glossary. Always use these translations:\n".$glossary;
        }

        try {
            $message = $this->client()->beta->messages->create(
                model: (string) config('services.anthropic.model', 'claude-opus-5-5'),
                maxTokens: 32000,
                system: $system,
                messages: [[
                    'role' => 'user',
                    'content' => "Translate into {$language}:\n".json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]],
                outputConfig: [
                    'effort' => (string) config('services.anthropic.effort', 'medium'),
                    'format' => [
                        'type' => 'json_schema',
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'items' => [
                                    'type' => 'array',
                                    'items' => [
                                        'type' => 'object',
                                        'properties' => ['id' => ['type' => 'string'], 'text' => ['type' => 'string']],
                                        'required' => ['id', 'text'],
                                        'additionalProperties' => false,
                                    ],
                                ],
                            ],
                            'required' => ['items'],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            abort(503, 'The AI key in the server settings was refused. Check ANTHROPIC_API_KEY.');
        } catch (APIConnectionException) {
            abort(504, 'The AI service did not answer in time. Please try again.');
        } catch (APIStatusException $e) {
            report($e);
            abort(502, 'The AI service could not draft this translation ('.($e->getType() ?: 'error').'). Please try again later.');
        }

        if ($message->stopReason === 'refusal') {
            abort(422, 'The AI declined to translate this item. Please translate it by hand.');
        }
        abort_if($message->stopReason === 'max_tokens', 422, 'This item is too long for one AI draft. Please translate it by hand.');

        $json = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $json = json_decode($block->text, true);
                break;
            }
        }

        $out = [];
        foreach ((array) ($json['items'] ?? []) as $row) {
            $id = (string) ($row['id'] ?? '');
            if (array_key_exists($id, $texts) && is_string($row['text'] ?? null) && trim($row['text']) !== '') {
                $out[$id] = $row['text'];
            }
        }

        return $out;
    }

    private function client(): Client
    {
        abort_unless(self::configured() || $this->client, 503,
            'AI translation is not set up yet: add ANTHROPIC_API_KEY to the server settings.');

        return $this->client ??= new Client(
            apiKey: (string) config('services.anthropic.key'),
            requestOptions: ['transporter' => new GuzzleClient(['timeout' => 240.0]), 'maxRetries' => 1],
        );
    }

    private function languageLabel(string $locale): string
    {
        foreach (Locale::pack()['languages'] as $lang) {
            if ($lang['code'] === $locale) {
                return (string) ($lang['label'] ?? $locale);
            }
        }

        return $locale;
    }

    /** Whether the item has any words to translate (pages with only links or pictures have none). */
    public function hasText(string $type, Model $record): bool
    {
        if (! self::supports($type)) {
            return true;
        }
        $texts = [];
        $this->collect($this->source($type, $record), '', $texts);

        return $texts !== [];
    }

    public static function supports(string $type): bool
    {
        return $type === 'pages' || isset(self::FIELDS[$type]);
    }

    public static function typeExists(string $type): bool
    {
        return isset(ContentTypes::MAP[$type]);
    }
}
