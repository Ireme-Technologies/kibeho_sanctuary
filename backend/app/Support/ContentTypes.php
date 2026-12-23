<?php

namespace App\Support;

use App\Models;
use Illuminate\Database\Eloquent\Model;

/** The structured content entities, keyed by their API route segment. */
class ContentTypes
{
    public const MAP = [
        'pages' => Models\PageSection::class,
        'news' => Models\NewsPost::class,
        'announcements' => Models\Announcement::class,
        'upcoming-pilgrimages' => Models\UpcomingPilgrimage::class,
        'mass-schedules' => Models\MassSchedule::class,
        'sacred-places' => Models\SacredPlace::class,
        'visionaries' => Models\Visionary::class,
        'mary-messages' => Models\MaryMessage::class,
        'official-prayers' => Models\OfficialPrayer::class,
        'spiritual-books' => Models\SpiritualBook::class,
        'audio-items' => Models\AudioItem::class,
        'videos' => Models\Video::class,
        'facilities' => Models\Facility::class,
        'travel-routes' => Models\TravelRoute::class,
        'pilgrimage-services' => Models\PilgrimageService::class,
        'activities' => Models\Activity::class,
        'communities' => Models\Community::class,
        'pastoral-team' => Models\PastoralTeamMember::class,
        'shrine-projects' => Models\ShrineProject::class,
        'testimonials' => Models\Testimonial::class,
    ];

    public static function find(string $type, ?string $id): ?Model
    {
        $class = self::MAP[$type] ?? null;
        if (! $class || $id === null || $id === '') {
            return null;
        }

        return $class::query()->where($type === 'pages' ? 'key' : 'id', $id)->first();
    }

    public static function id(string $type, Model $record): string
    {
        return (string) ($type === 'pages' ? $record->key : $record->getKey());
    }

    public static function typeOf(Model $record): ?string
    {
        return array_search(get_class($record), self::MAP, true) ?: null;
    }

    public static function label(Model $record): string
    {
        foreach (['title', 'name', 'label', 'author_name', 'key', 'origin'] as $field) {
            if (filled($record->getAttribute($field))) {
                return mb_substr((string) $record->getAttribute($field), 0, 200);
            }
        }

        return '#'.$record->getKey();
    }

    /** Fingerprint of the live record, to notice edits made after a change was submitted. */
    public static function hash(?Model $record): ?string
    {
        return $record
            ? sha1(json_encode(collect($record->getRawOriginal())->except(['updated_at'])->all()))
            : null;
    }
}
