<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Content the public can open, share or download, and where it lives on the site.
 * Used for the WhatsApp/Facebook link previews and for the statistics page.
 */
class Publications
{
    /** type => [label, public path ({slug} is replaced), description column, image column] */
    public const MAP = [
        'announcements' => ['Announcements', '/announcements/{slug}', 'body', 'image'],
        'news' => ['News', '/news/{slug}', 'body', 'cover_image'],
        'upcoming-pilgrimages' => ['Celebrations', '/pilgrimages/{slug}', 'description', 'image'],
        'shrine-projects' => ['Projects', '/support/projects/{slug}', 'short_description', 'cover_image'],
        'pastoral-team' => ['Pastoral team', '/shrine/pastoral-team/{slug}', 'bio', 'photo'],
        'communities' => ['Communities', '/shrine/communities/{slug}', 'description', 'cover_image'],
        'visionaries' => ['Visionaries', '/shrine/visionaries/{slug}', 'description', 'photo'],
        'spiritual-books' => ['Books', '/spirituality/books', 'description', 'cover_image'],
        'audio-items' => ['Audio', '/news/audio', 'description', 'cover_image'],
        'videos' => ['Videos', '/news/videos', 'description', 'thumbnail_url'],
        'mary-messages' => ['Messages of Mary', '/shrine/messages', 'body', 'image'],
        'pages' => ['Pages', null, null, null],
    ];

    public const ACTIONS = ['view', 'download', 'share', 'play'];

    public const CHANNELS = ['whatsapp', 'facebook', 'x', 'telegram', 'email', 'native', 'copy'];

    public const SOURCES = ['whatsapp', 'facebook', 'instagram', 'x', 'telegram', 'email', 'shared', 'search', 'link', 'direct'];

    public static function tracked(string $type): bool
    {
        return isset(self::MAP[$type]) && isset(ContentTypes::MAP[$type]);
    }

    /** By id, or by slug for the link previews. */
    public static function find(string $type, string $key, bool $bySlug = false): ?Model
    {
        if (! self::tracked($type)) {
            return null;
        }
        if (! $bySlug || $type === 'pages') {
            return ContentTypes::find($type, $key);
        }
        $class = ContentTypes::MAP[$type];

        return $class::query()->where('slug', $key)->first();
    }

    public static function label(string $type): string
    {
        return self::MAP[$type][0] ?? $type;
    }

    public static function path(string $type, ?Model $record): ?string
    {
        $pattern = self::MAP[$type][1] ?? null;
        if (! $pattern || ! $record) {
            return null;
        }
        if (str_contains($pattern, '{slug}')) {
            $slug = $record->getAttribute('slug');

            return $slug ? str_replace('{slug}', rawurlencode((string) $slug), $pattern) : null;
        }

        return $pattern;
    }

    public static function visible(?Model $record): bool
    {
        if (! $record) {
            return false;
        }
        if (array_key_exists('is_published', $record->getAttributes()) && ! $record->is_published) {
            return false;
        }

        return true;
    }

    /** Older short texts, used for the preview only when the main text is empty. */
    private const OLD_SHORT = [
        'announcements' => 'summary',
        'news' => 'excerpt',
        'upcoming-pilgrimages' => 'short_description',
        'visionaries' => 'summary',
        'mary-messages' => 'summary',
    ];

    /** Title, description and picture in the visitor's language. */
    public static function preview(string $type, Model $record, string $locale): array
    {
        [, , $descCol, $imageCol] = self::MAP[$type];
        $titleCol = $record->getAttribute('title') !== null ? 'title' : 'name';
        $shortCol = self::OLD_SHORT[$type] ?? null;
        $fields = array_values(array_filter([$titleCol, $descCol, $shortCol]));
        $base = [];
        foreach ($fields as $field) {
            $base[$field] = $record->getAttribute($field);
        }
        $text = Locale::resolve($base, $record->getAttribute('translations'), $fields, $locale);

        return [
            'title' => (string) ($text[$titleCol] ?? ContentTypes::label($record)),
            'description' => $descCol ? (string) Locale::shortText($text, $descCol, (string) $shortCol, 200) : '',
            'image' => $imageCol ? $record->getAttribute($imageCol) : null,
        ];
    }

    public static function plain(string $html, int $limit = 200): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return mb_strlen($text) > $limit ? rtrim(mb_substr($text, 0, $limit - 1)).'…' : $text;
    }
}
