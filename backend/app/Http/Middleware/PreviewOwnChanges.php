<?php

namespace App\Http\Middleware;

use App\Models\ContentChange;
use App\Services\EditorialService;
use App\Support\ContentTypes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Editors and translators see their own waiting edits as if they were live. Nobody else does. */
class PreviewOwnChanges
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || ! isset(ContentTypes::MAP[(string) $request->segment(2)])) {
            return $next($request);
        }

        $user = Auth::guard('web')->user();
        if (! $user || ! in_array($user->role, ['editor', 'translator'], true)
            || ! ContentChange::query()->open()->where('user_id', $user->id)->exists()) {
            return $next($request);
        }

        DB::beginTransaction();
        try {
            app(EditorialService::class)->previewFor($user);

            return $next($request);
        } finally {
            DB::rollBack();
        }
    }
}
