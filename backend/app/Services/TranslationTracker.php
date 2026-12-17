<?php

namespace App\Services;

use App\Models\ContentChange;
use App\Support\ContentTypes;
use App\Support\Locale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers which source text each translation was made from, so editors can
 * see which translations are missing and which are out of date.
 */
class TranslationTracker
{
    public function recordSave(Model $record): void
    {
        $type = ContentTypes::typeOf($record);
        $packs = $record->getAttribute('translations');
        if (! $type || ! is_array($packs) || ! $this->ready()) {
            return;
        }

        $original = $record->getOriginal(); // still empty while a new record is being saved
        $before = is_array($original['translations'] ?? null) ? $original['translations'] : [];

        foreach ($packs as $locale => $pack) {
            if ($locale === Locale::default() || ! $this->filled($pack)) {
                continue;
            }
            $key = ['subject_type' => $type, 'subject_id' => ContentTypes::id($type, $record), 'locale' => $locale];

            if ($this->hash($before[$locale] ?? null) !== $this->hash($pack)) {
                $this->store($key, $this->sourceHash($record->attributesToArray(), $pack));
            } elseif (! DB::table('translation_states')->where($key)->exists()) {
                // First time we see it: it was made from the text as it stood before this save.
                $this->store($key, $this->sourceHash($original, $pack));
            }
        }
    }

    public function confirm(Model $record, string $locale): void
    {
        $type = ContentTypes::typeOf($record);
        $pack = $record->translations[$locale] ?? null;
        if ($type && $this->filled($pack)) {
            $this->store(
                ['subject_type' => $type, 'subject_id' => ContentTypes::id($type, $record), 'locale' => $locale],
                $this->sourceHash($record->attributesToArray(), $pack)
            );
        }
    }

    /** Every language added in the admin, public or not, so hidden languages can be finished first. */
    public function report(?array $locales = null): array
    {
        $locales ??= array_values(array_diff(Locale::codes(), [Locale::default()]));
        $translator = app(AiTranslator::class);
        $waiting = [];
        ContentChange::query()->open()->where('type', 'translation')->get(['subject_type', 'subject_id', 'payload'])
            ->each(function (ContentChange $change) use (&$waiting) {
                foreach (array_keys($change->payload ?? []) as $code) {
                    $waiting["{$change->subject_type}|{$change->subject_id}|{$code}"] = true;
                }
            });
        $states = DB::table('translation_states')->get()
            ->keyBy(fn ($row) => "{$row->subject_type}|{$row->subject_id}|{$row->locale}");
        $items = [];
        $totals = array_fill_keys($locales, ['ok' => 0, 'missing' => 0, 'outdated' => 0]);

        foreach (ContentTypes::MAP as $type => $class) {
            foreach ($class::query()->get() as $record) {
                $id = ContentTypes::id($type, $record);
                if ($type === 'pages' && preg_match('/^(headers|footers)\./', $id)) {
                    continue;
                }
                $status = [];
                $review = [];
                $hasText = $translator->hasText($type, $record);
                foreach ($locales as $locale) {
                    if (isset($waiting["{$type}|{$id}|{$locale}"])) {
                        $review[] = $locale;
                    }
                    if (! $hasText) {
                        $status[$locale] = 'ok';
                        $totals[$locale]['ok']++;

                        continue;
                    }
                    $pack = $record->translations[$locale] ?? null;
                    $state = $states["{$type}|{$id}|{$locale}"] ?? null;
                    $status[$locale] = ! $this->filled($pack) ? 'missing'
                        : ($state && $state->source_hash !== $this->sourceHash($record->attributesToArray(), $pack)
                            ? 'outdated' : 'ok');
                    $totals[$locale][$status[$locale]]++;
                }
                $items[] = [
                    'type' => $type, 'id' => $id, 'label' => ContentTypes::label($record),
                    'status' => $status, 'waiting' => $review,
                ];
            }
        }

        return [
            'defaultLocale' => Locale::default(),
            'locales' => $locales,
            'public' => array_values(array_intersect($locales, Locale::publicCodes())),
            'totals' => $totals,
            'items' => $items,
        ];
    }

    /** Items still missing or out of date in one language. */
    public function unfinished(string $locale): int
    {
        $total = $this->report([$locale])['totals'][$locale] ?? ['missing' => 0, 'outdated' => 0];

        return $total['missing'] + $total['outdated'];
    }

    private function store(array $key, string $hash): void
    {
        DB::table('translation_states')->updateOrInsert($key, ['source_hash' => $hash, 'updated_at' => now()]);
    }

    /** Hash only the source text that this translation actually covers. */
    private function sourceHash(array $source, array $pack): string
    {
        return $this->hash($this->pick($source, $pack));
    }

    private function pick(array $source, array $pack): array
    {
        $out = [];
        foreach ($pack as $key => $value) {
            $base = $source[$key] ?? null;
            $out[$key] = is_array($value) && is_array($base) ? $this->pick($base, $value) : $base;
        }

        return $out;
    }

    private function hash($value): string
    {
        return sha1(json_encode($this->sorted($value)));
    }

    private function sorted($value)
    {
        if (is_array($value)) {
            ksort($value); // MySQL reorders JSON keys
            $value = array_map(fn ($item) => $this->sorted($item), $value);
        }

        return $value;
    }

    private function filled($value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if ($this->filled($item)) {
                    return true;
                }
            }

            return false;
        }

        return trim(strip_tags(str_replace('&nbsp;', ' ', (string) $value))) !== '';
    }

    private function ready(): bool
    {
        static $ready = false;

        return $ready = $ready ?: Schema::hasTable('translation_states');
    }
}
