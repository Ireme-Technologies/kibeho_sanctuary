<?php

namespace App\Http\Middleware;

use App\Models\ContentChange;
use App\Services\EditorialService;
use App\Support\ContentTypes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Draft → Review → Publication. Publishers' edits go live and are logged;
 * editors' and translators' edits wait for a publisher.
 */
class EditorialWorkflow
{
    public function __construct(private EditorialService $editorial) {}

    public function handle(Request $request, Closure $next): Response
    {
        $type = (string) $request->segment(2);
        if ($request->isMethod('GET') || ! isset(ContentTypes::MAP[$type])) {
            return $next($request);
        }

        $user = $request->user();
        $segmentId = $request->segment(3) !== null ? rawurldecode($request->segment(3)) : null;
        $record = ContentTypes::find($type, $segmentId);
        $isReorder = $segmentId === 'reorder';
        $id = $record ? ContentTypes::id($type, $record) : $segmentId;

        if ($user->publishesDirectly($type)) {
            return $this->direct($request, $next, $type, $record, $isReorder);
        }

        abort_if($isReorder, 403, 'Only a publisher can change the order.');

        if ($user->role === 'translator') {
            abort_unless($request->isMethod('PUT') && $record, 403, 'Translators can only edit existing items.');
            $packs = Arr::only((array) $request->input('translations', []), $user->locales ?? []);
            $live = $record->translations ?? [];
            $packs = array_filter($packs, fn ($pack, $code) => is_array($pack) && $pack != ($live[$code] ?? null), ARRAY_FILTER_USE_BOTH);
            abort_if(! $packs, 422, 'Nothing to send: you can only change text in your own languages ('.implode(', ', $user->locales ?? []).').');

            $this->editorial->submit($user, 'translation', [
                'subject_type' => $type, 'subject_id' => $id, 'payload' => $packs,
            ], $record);

            return $this->waiting();
        }

        // Editor, new item: saved straight away, but hidden until approved.
        if ($request->isMethod('POST')) {
            abort_if($type === 'pages', 403, 'Only a publisher can add a page.');
            $request->merge(['is_published' => false]);
            $response = $next($request);
            if ($response->isSuccessful() && ($newId = json_decode($response->getContent(), true)['id'] ?? null)) {
                $this->editorial->submit($user, 'publish', [
                    'subject_type' => $type, 'subject_id' => (string) $newId,
                ], ContentTypes::find($type, (string) $newId));
                $this->mark($response);
            }

            return $response;
        }

        abort_unless($record || $type === 'pages', 404);

        // Editor, hidden item: edit freely; it stays hidden and in the queue.
        if ($type !== 'pages' && ! $record->is_published) {
            $request->isMethod('PUT') && $request->merge(['is_published' => false]);
            $before = $record->getRawOriginal();
            $label = ContentTypes::label($record);
            $response = $next($request);
            if ($response->isSuccessful()) {
                if ($request->isMethod('DELETE')) {
                    $this->close($type, $id);
                    $this->editorial->log($user, 'delete', $type, $id, $label, $before);
                } else {
                    $this->editorial->submit($user, 'publish', ['subject_type' => $type, 'subject_id' => $id], $record->fresh());
                    $this->mark($response);
                }
            }

            return $response;
        }

        // Editor, live item: rehearse the save so mistakes show now, then undo it and queue it.
        $open = ContentChange::query()->open()->where(['subject_type' => $type, 'subject_id' => $id])->first();
        abort_if($open && $open->user_id !== $user->id, 409,
            'Another change to this item is waiting for review. Ask the publisher to decide on it first.');

        DB::beginTransaction();
        try {
            $response = $next($request);
        } finally {
            DB::rollBack();
        }

        if ($response->isSuccessful()) {
            $this->editorial->submit($user, $request->isMethod('DELETE') ? 'delete' : 'update', [
                'subject_type' => $type, 'subject_id' => $id,
                'method' => $request->method(), 'path' => $request->path(), 'payload' => $request->all(),
            ], $record);
            $this->mark($response);
        }

        return $response;
    }

    private function direct(Request $request, Closure $next, string $type, $record, bool $isReorder): Response
    {
        $before = $record?->getRawOriginal();
        $label = $record ? ContentTypes::label($record) : null;
        $response = $next($request);
        if (! $response->isSuccessful()) {
            return $response;
        }

        if (! $isReorder) {
            $body = json_decode($response->getContent(), true) ?: [];
            $id = $record ? ContentTypes::id($type, $record)
                : (string) ($type === 'pages' ? ($body['key'] ?? $request->segment(3)) : ($body['id'] ?? ''));
            $current = ContentTypes::find($type, $id);
            $action = $request->isMethod('DELETE') ? 'delete' : ($record ? 'update' : 'create');

            if ($action === 'delete') {
                $this->close($type, $id);
            } elseif ($current?->is_published) {
                ContentChange::query()->open()->where(['subject_type' => $type, 'subject_id' => $id, 'type' => 'publish'])
                    ->update(['status' => 'published', 'reviewer_name' => $request->user()->actorName(), 'reviewed_at' => now()]);
            }
            $this->editorial->log($request->user(), $action, $type, $id, $current ? ContentTypes::label($current) : $label, $before);
        }

        return $response;
    }

    private function close(string $type, string $id): void
    {
        ContentChange::query()->open()->where(['subject_type' => $type, 'subject_id' => $id])->update(['status' => 'withdrawn']);
    }

    private function waiting(): Response
    {
        return $this->mark(response()->json(['message' => 'Sent for review.']));
    }

    private function mark(Response $response): Response
    {
        $response->setStatusCode(202);
        $response->headers->set('X-Review', 'pending');

        return $response;
    }
}
