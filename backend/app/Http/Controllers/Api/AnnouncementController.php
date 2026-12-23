<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\PosterReader;
use App\Support\Locale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AnnouncementController extends Controller
{
    public function index(Request $request)
    {
        $locale = Locale::fromRequest($request);
        $query = Announcement::query()->orderByDesc('published_at')->orderByDesc('id');
        $this->onlyPublic($query);

        if ($request->boolean('pinned')) {
            $query->whereDate('pinned_until', '>=', today());
        }

        return response()->json(
            $query->get()->map(fn (Announcement $item) => $this->transform($item, $locale))
        );
    }

    public function show(Request $request, string $slug)
    {
        $query = Announcement::query()->where('slug', $slug);
        $this->onlyPublic($query);

        return response()->json($this->transform($query->firstOrFail(), Locale::fromRequest($request)));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?? '' ?: $data['title']);
        $data['published_at'] ??= today();
        $item = Announcement::create($data);

        return response()->json($this->transform($item, Locale::fromRequest($request)), 201);
    }

    public function update(Request $request, Announcement $announcement)
    {
        $data = $this->validated($request, $announcement->id);
        if (array_key_exists('slug', $data)) {
            if (blank($data['slug'])) {
                unset($data['slug']);
            } else {
                $data['slug'] = $this->uniqueSlug($data['slug'], $announcement->id);
            }
        }
        $announcement->update($data);

        return response()->json($this->transform($announcement->fresh(), Locale::fromRequest($request)));
    }

    public function destroy(Announcement $announcement)
    {
        $announcement->delete();

        return response()->json(['message' => 'Deleted.']);
    }

    /** Reads the words on an uploaded poster or PDF, for the admin to check and save. */
    public function readText(Request $request, PosterReader $reader)
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:500']]);
        @set_time_limit(200);

        return response()->json($reader->read($data['url']));
    }

    /** Visitors see published items whose date has come; staff see everything. */
    private function onlyPublic(Builder $query): void
    {
        if (Auth::guard('web')->user()?->isStaff()) {
            return;
        }
        $query->where('is_published', true)
            ->where(fn ($q) => $q->whereNull('published_at')->orWhereDate('published_at', '<=', today()));
    }

    private function uniqueSlug(string $text, ?int $ignoreId = null): string
    {
        $base = Str::slug($text) ?: 'announcement';
        $slug = $base;
        $n = 2;
        while (Announcement::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $required = $ignoreId ? 'sometimes' : 'required';

        return $request->validate([
            'slug' => ['nullable', 'string', 'max:255'],
            'title' => [$required, 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'body' => ['nullable', 'string'],
            'category' => ['nullable', 'string', 'max:100'],
            'image' => ['nullable', 'string', 'max:500'],
            'file_url' => ['nullable', 'string', 'max:500'],
            'file_name' => ['nullable', 'string', 'max:255'],
            'published_at' => ['nullable', 'date'],
            'pinned_until' => ['nullable', 'date'],
            'is_published' => ['boolean'],
            'translations' => ['nullable', 'array'],
        ]);
    }

    private function transform(Announcement $item, ?string $locale = null): array
    {
        $fields = ['title', 'summary', 'body', 'category'];
        $base = $item->only($fields);
        $text = Locale::resolve($base, $item->translations, $fields, $locale);

        return [
            'id' => $item->id,
            'slug' => $item->slug,
            'title' => $text['title'],
            'summary' => Locale::shortText($text, 'body', 'summary'),
            'body' => $text['body'],
            'category' => $text['category'],
            'image' => $item->image,
            'fileUrl' => $item->file_url,
            'fileName' => $item->file_name,
            'publishedAt' => optional($item->published_at)->toDateString(),
            'pinnedUntil' => optional($item->pinned_until)->toDateString(),
            'isPinned' => $item->pinned_until && $item->pinned_until->gte(today()),
            'isPublished' => $item->is_published,
            'translations' => $item->translations ?? [],
        ];
    }
}
