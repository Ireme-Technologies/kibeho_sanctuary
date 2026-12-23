<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Forms now ask for one text; the short card text is made from it. Items that only had the
 * short text get it copied into the main text (in every language) so nothing disappears.
 * Nothing is deleted: the old short texts stay in the database.
 */
return new class extends Migration
{
    private const PAIRS = [
        'announcements' => ['summary', 'body'],
        'news_posts' => ['excerpt', 'body'],
        'mary_messages' => ['summary', 'body'],
        'sacred_places' => ['short_description', 'description'],
        'upcoming_pilgrimages' => ['short_description', 'description'],
        'visionaries' => ['summary', 'description'],
    ];

    public function up(): void
    {
        foreach (self::PAIRS as $table => [$short, $long]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumns($table, [$short, $long])) {
                continue;
            }
            $hasTranslations = Schema::hasColumn($table, 'translations');
            $columns = array_merge(['id', $short, $long], $hasTranslations ? ['translations'] : []);

            DB::table($table)->select($columns)->orderBy('id')->each(function ($row) use ($table, $short, $long, $hasTranslations) {
                $update = [];
                if (! $this->filled($row->{$long}) && $this->filled($row->{$short})) {
                    $update[$long] = $this->asHtml($row->{$short});
                }

                if ($hasTranslations && $row->translations) {
                    $translations = json_decode($row->translations, true);
                    $changed = false;
                    if (is_array($translations)) {
                        foreach ($translations as $code => $values) {
                            if (is_array($values) && ! $this->filled($values[$long] ?? null) && $this->filled($values[$short] ?? null)) {
                                $translations[$code][$long] = $this->asHtml($values[$short]);
                                $changed = true;
                            }
                        }
                    }
                    if ($changed) {
                        $update['translations'] = json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }

                if ($update) {
                    DB::table($table)->where('id', $row->id)->update($update);
                }
            });
        }
    }

    public function down(): void
    {
        // The copied text is kept: removing it could delete what editors have written since.
    }

    private function filled($value): bool
    {
        return is_string($value) && trim(strip_tags($value)) !== '';
    }

    private function asHtml(string $text): string
    {
        $text = trim($text);
        if (preg_match('/<(p|div|h[1-6]|ul|ol|blockquote)\b/i', $text)) {
            return $text;
        }
        if (preg_match('/<[a-z][^>]*>/i', $text)) {
            return '<p>'.$text.'</p>';
        }

        return collect(preg_split('/\n\s*\n/', $text))
            ->map(fn ($part) => '<p>'.nl2br(e(trim($part)), false).'</p>')
            ->implode('');
    }
};
