<?php

namespace App\Services;

use App\Models\ContentChange;
use App\Models\User;
use App\Support\ContentTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;

class EditorialService
{
    /** One open change per item: resubmitting replaces the author's earlier one. */
    public function submit(User $user, string $type, array $attributes, ?Model $record): ContentChange
    {
        $subject = Arr::only($attributes, ['subject_type', 'subject_id']);
        $open = ContentChange::query()->open()->where($subject)->first();

        // A translator and an editor may not overwrite each other's waiting work.
        abort_if($open && $open->user_id !== $user->id, 409,
            'Another change to this item is waiting for review. Ask the publisher to decide on it first.');

        $values = array_merge($attributes, [
            'user_id' => $user->id,
            'author_name' => $user->actorName(),
            'type' => $type,
            'status' => 'pending',
            'label' => $record ? ContentTypes::label($record) : ($attributes['subject_id'] ?? null),
            'base_hash' => ContentTypes::hash($record),
            'comment' => null,
        ]);

        if ($open) {
            // A second save that sends only some fields (Hide, for example) must not drop the first one's.
            if ($type === 'update' && $open->type === 'update') {
                $values['payload'] = array_merge($open->payload ?? [], $values['payload'] ?? []);
            }
            $open->update($values);

            return $open;
        }

        return ContentChange::create($values);
    }

    public function log(User $user, string $action, string $type, ?string $id, ?string $label, ?array $before): void
    {
        ContentChange::create([
            'user_id' => $user->id, 'author_name' => $user->actorName(), 'type' => $action, 'status' => 'published',
            'subject_type' => $type, 'subject_id' => $id, 'label' => $label, 'before' => $before,
            'reviewer_name' => $user->actorName(), 'reviewed_at' => now(),
        ]);
    }

    /** Apply a stored change to the live record. */
    public function apply(ContentChange $change): void
    {
        $record = ContentTypes::find($change->subject_type, $change->subject_id);

        if ($change->type === 'publish') {
            abort_unless($record, 404, 'This item no longer exists.');
            $record->is_published = true;
            if ($change->subject_type === 'news' && ! $record->published_at) {
                $record->published_at = now();
            }
            $record->save();
        } elseif ($change->type === 'translation') {
            abort_unless($record, 404, 'This item no longer exists.');
            $record->translations = array_merge($record->translations ?? [], $change->payload ?? []);
            $record->save();
        } else {
            $this->replay($change->method, $change->path, $change->payload ?? []);
        }
    }

    /** Show an author their own waiting edits. Caller rolls the transaction back. */
    public function previewFor(User $user): void
    {
        ContentChange::query()->open()->where('user_id', $user->id)
            ->whereIn('type', ['update', 'translation'])->get()
            ->each(function (ContentChange $change) {
                try {
                    DB::transaction(fn () => $this->apply($change));
                } catch (\Throwable) {
                    // One stale change must not hide the rest of the admin.
                }
            });
    }

    public function restore(ContentChange $change): void
    {
        $class = ContentTypes::MAP[$change->subject_type] ?? null;
        abort_unless($class && is_array($change->before), 422, 'There is no earlier version to restore.');

        $query = DB::table((new $class)->getTable())->where('id', $change->before['id']);
        $query->exists() ? $query->update(Arr::except($change->before, ['id'])) : $query->insert($change->before);
    }

    private function replay(string $method, string $path, array $payload): void
    {
        $original = app('request');
        $request = Request::create('/'.ltrim($path, '/'), $method, $payload);
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(fn () => $original->user());

        $router = app('router');
        $route = $router->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');

        try {
            $router->substituteBindings($route);
            $router->substituteImplicitBindings($route);
            $response = $router->toResponse($request, $route->run());
            abort_if($response->getStatusCode() >= 400, 422, 'The change could not be applied.');
        } finally {
            app()->instance('request', $original);
            Facade::clearResolvedInstance('request');
        }
    }
}
