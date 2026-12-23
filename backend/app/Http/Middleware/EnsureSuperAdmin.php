<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Decides which staff roles may use which part of the admin API. */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isStaff() || ! in_array($user->accessRole(), $this->allowed($request), true)) {
            return response()->json(['message' => 'Your role does not allow this.'], 403);
        }

        return $next($request);
    }

    private function allowed(Request $request): array
    {
        $area = $request->segment(2);
        $sub = $request->segment(3);
        $read = $request->isMethod('GET');

        return match (true) {
            in_array($area, ['users', 'settings', 'backup', 'form-routing'], true) => ['super_admin'],
            $area === 'i18n' => ['super_admin', 'publisher'],
            $area === 'ai' => ['super_admin', 'publisher', 'editor'],
            $area === 'statistics' => ['super_admin', 'publisher', 'editor', 'media_manager', 'pilgrim_office'],
            $area === 'cms-audit' => ['super_admin', 'publisher', 'editor', 'translator', 'media_manager'],
            in_array($area, ['contact-messages', 'pilgrim-enquiries', 'accommodation-reservations'], true)
                => ['super_admin', 'publisher', 'pilgrim_office'],
            $area === 'media' && $read => ['super_admin', 'publisher', 'editor', 'translator', 'media_manager'],
            $area === 'media' && $sub === 'site-assets' => ['super_admin'],
            $area === 'media' && ($sub === null || ($request->isMethod('PUT') && $sub !== 'reorder'))
                => ['super_admin', 'publisher', 'editor', 'media_manager'],
            $area === 'media' => ['super_admin', 'publisher', 'media_manager'],
            $area === 'videos' => ['super_admin', 'publisher', 'editor', 'translator', 'media_manager'],
            default => ['super_admin', 'publisher', 'editor', 'translator'],
        };
    }
}
