<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContentChange;
use App\Models\Setting;
use App\Services\AiTranslator;
use App\Services\EditorialService;
use App\Services\TranslationTracker;
use App\Support\ContentTypes;
use App\Support\Locale;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ContentChangeController extends Controller
{
    public function __construct(private EditorialService $editorial) {}

    public function index(Request $request)
    {
        $query = ContentChange::query()->orderByDesc('id');
        $request->query('status') === 'history'
            ? $query->whereNotIn('status', ContentChange::OPEN)
            : $query->open();
        if (! $request->user()->canPublish()) {
            $query->where('user_id', $request->user()->id);
        }

        return response()->json($query->limit(100)->get()->map(fn (ContentChange $change) => [
            'id' => $change->id,
            'type' => $change->type,
            'status' => $change->status,
            'subject' => $change->subject_type,
            'label' => $change->label,
            'author' => $change->author_name,
            'reviewer' => $change->reviewer_name,
            'comment' => $change->comment,
            'mine' => $change->user_id === $request->user()->id,
            'canRestore' => $request->user()->canPublish() && $change->status === 'published' && is_array($change->before),
            'updatedAt' => $change->updated_at,
            'diff' => in_array($change->status, ContentChange::OPEN, true) ? $this->diff($change) : [],
        ]));
    }

    public function count(Request $request)
    {
        $query = ContentChange::query();
        $request->user()->canPublish()
            ? $query->where('status', 'pending')
            : $query->where('status', 'returned')->where('user_id', $request->user()->id);

        return response()->json([
            'count' => $query->count(),
            // The person's own edits that visitors cannot see yet.
            'waiting' => ContentChange::query()->open()->where('user_id', $request->user()->id)->count(),
        ]);
    }

    public function approve(Request $request, ContentChange $contentChange)
    {
        $this->publisherOnly($request);
        abort_unless($contentChange->status === 'pending', 422, 'This change is not waiting for review.');

        $record = ContentTypes::find($contentChange->subject_type, $contentChange->subject_id);
        if (in_array($contentChange->type, ['update', 'delete'], true) && ! $request->boolean('force')
            && ContentTypes::hash($record) !== $contentChange->base_hash) {
            return response()->json([
                'message' => 'The live version changed after this was submitted. Approving will overwrite that newer edit.',
                'conflict' => true,
            ], 409);
        }

        DB::transaction(function () use ($request, $contentChange, $record) {
            $before = $record?->getRawOriginal();
            $this->editorial->apply($contentChange);
            $contentChange->update([
                'status' => 'published', 'before' => $before,
                'reviewer_name' => $request->user()->actorName(), 'reviewed_at' => now(),
            ]);
        });

        return response()->json(['message' => 'Published.']);
    }

    public function sendBack(Request $request, ContentChange $contentChange)
    {
        $this->publisherOnly($request);
        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']]);
        abort_unless($contentChange->status === 'pending', 422, 'This change is not waiting for review.');
        $contentChange->update([
            'status' => 'returned', 'comment' => $data['comment'],
            'reviewer_name' => $request->user()->actorName(), 'reviewed_at' => now(),
        ]);

        return response()->json(['message' => 'Sent back to the author.']);
    }

    public function withdraw(Request $request, ContentChange $contentChange)
    {
        abort_unless($contentChange->user_id === $request->user()->id || $request->user()->canPublish(), 403);
        abort_unless(in_array($contentChange->status, ContentChange::OPEN, true), 422);
        $contentChange->update(['status' => 'withdrawn']);

        return response()->json(['message' => 'Withdrawn.']);
    }

    public function restore(Request $request, ContentChange $contentChange)
    {
        $this->publisherOnly($request);
        DB::transaction(function () use ($request, $contentChange) {
            $current = ContentTypes::find($contentChange->subject_type, $contentChange->subject_id)?->getRawOriginal();
            $this->editorial->restore($contentChange);
            $this->editorial->log($request->user(), 'restore', $contentChange->subject_type, $contentChange->subject_id, $contentChange->label, $current);
        });

        return response()->json(['message' => 'Earlier version restored.']);
    }

    public function translations(Request $request, TranslationTracker $tracker)
    {
        return response()->json($tracker->report());
    }

    public function confirmTranslation(Request $request, TranslationTracker $tracker)
    {
        $data = $request->validate(['type' => ['required', 'string'], 'id' => ['required', 'string'], 'locale' => ['required', 'string']]);
        abort_unless($request->user()->canPublish()
            || in_array($data['locale'], $request->user()->locales ?? [], true), 403, 'This is not one of your languages.');
        $record = ContentTypes::find($data['type'], $data['id']);
        abort_unless($record, 404);
        $tracker->confirm($record, $data['locale']);

        return response()->json(['message' => 'Marked as up to date.']);
    }

    /**
     * Ask Claude for a translation draft. It waits in the review queue like a
     * translator's work: nothing reaches visitors until a publisher approves it.
     */
    public function aiDraft(Request $request, AiTranslator $translator)
    {
        $data = $request->validate([
            'type' => ['required', 'string'], 'id' => ['required', 'string'],
            'locale' => ['required', 'string', 'regex:'.Locale::CODE_PATTERN],
        ]);
        $user = $request->user();
        abort_unless($user->canPublish() || in_array($data['locale'], $user->locales ?? [], true), 403, 'This is not one of your languages.');
        abort_unless(in_array($data['locale'], Locale::codes(), true) && $data['locale'] !== Locale::default(), 422,
            'Choose one of the site\'s other languages.');
        abort_unless(AiTranslator::supports($data['type']), 422, 'This kind of item cannot be translated here.');
        $record = ContentTypes::find($data['type'], $data['id']);
        abort_unless($record, 404);

        @set_time_limit(300);
        $pack = $translator->draft($data['type'], $record, $data['locale']);

        $change = $this->editorial->submit($user, 'translation', [
            'subject_type' => $data['type'], 'subject_id' => ContentTypes::id($data['type'], $record),
            'payload' => [$data['locale'] => $pack],
        ], $record);
        $change->update(['author_name' => $user->actorName().' (AI draft)']);

        return response()->json(['message' => 'Draft ready for review.', 'change' => $change->id], 201);
    }

    public function glossary()
    {
        return response()->json(['text' => AiTranslator::glossary(), 'configured' => AiTranslator::configured()]);
    }

    public function saveGlossary(Request $request)
    {
        $this->publisherOnly($request);
        $data = $request->validate(['text' => ['nullable', 'string', 'max:20000']]);
        Setting::updateOrCreate(['key' => 'translation_glossary'], ['value' => ['text' => (string) ($data['text'] ?? '')]]);

        return $this->glossary();
    }

    private function publisherOnly(Request $request): void
    {
        abort_unless($request->user()->canPublish(), 403, 'Only a publisher can do this.');
    }

    private function diff(ContentChange $change): array
    {
        $record = ContentTypes::find($change->subject_type, $change->subject_id);
        $live = $record ? $record->attributesToArray() : [];
        [$old, $new] = match ($change->type) {
            'publish' => [[], Arr::except($live, ['id', 'slug', 'created_at', 'updated_at', 'is_published', 'sort_order'])],
            'translation' => [['translations' => Arr::only($live['translations'] ?? [], array_keys($change->payload ?? []))], ['translations' => $change->payload]],
            'update' => [Arr::only($live, array_keys($change->payload ?? [])), $change->payload ?? []],
            default => [[], []],
        };
        $old = Arr::dot($old);
        $new = Arr::dot($new);

        $rows = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $field) {
            $a = $this->text($old[$field] ?? null);
            $b = $this->text($new[$field] ?? null);
            if ($a !== $b) {
                $rows[] = ['field' => $field, 'before' => $a, 'after' => $b];
            }
        }

        return array_slice($rows, 0, 80);
    }

    private function text($value): string
    {
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_array($value)) {
            return $value ? json_encode($value) : '';
        }
        $text = preg_replace('/T00:00:00.*$/', '', (string) $value);

        return mb_substr(trim(html_entity_decode(strip_tags(preg_replace('/<\/(p|li|h\d|div)>|<br\s*\/?>/i', "\n", $text)))), 0, 4000);
    }
}
