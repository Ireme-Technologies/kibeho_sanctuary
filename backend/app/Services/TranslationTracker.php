<?php

namespace App\Services;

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

    public function report(): array
    {
        $locales = array_values(array_diff(Locale::publicCodes(), [Locale::default()]));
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
                foreach ($locales as $locale) {
                    $pack = $record->translations[$locale] ?? null;
                    $state = $states["{$type}|{$id}|{$locale}"] ?? null;
                    $status[$locale] = ! $this->filled($pack) ? 'missing'
                        : ($state && $state->source_hash !== $this->sourceHash($record->attributesToArray(), $pack)
                            ? 'outdated' : 'ok');
                    $totals[$locale][$status[$locale]]++;
                }
                $items[] = ['type' => $type, 'id' => $id, 'label' => ContentTypes::label($record), 'status' => $status];
            }
        }

        return ['defaultLocale' => Locale::default(), 'locales' => $locales, 'totals' => $totals, 'items' => $items];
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
