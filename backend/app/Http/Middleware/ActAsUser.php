<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * An administrator can work as another staff member, to test or demonstrate
 * that person's screens without signing out. Only that person's permissions
 * apply, and every change records the administrator's name too.
 */
class ActAsUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $targetId = $request->header('X-Act-As');
        if (! $targetId) {
            return $next($request);
        }

        // Signing in or out always concerns the administrator's own account.
        $admin = Auth::guard('web')->user();
        if (! $admin || ! $admin->isSuperAdmin() || $request->is('api/login', 'api/logout')) {
            return $next($request);
        }

        // Only other staff, never another administrator or a pilgrim. Anything else: carry on as yourself.
        $target = User::query()->find((int) $targetId);
        if (! $target || ! $target->isStaff() || $target->isSuperAdmin()) {
            return $next($request);
        }

        $target->actingAdmin = $admin;
        // Authentication may already have run: replace the user on every guard and on the request.
        Auth::guard('web')->setUser($target);
        Auth::guard('sanctum')->setUser($target);
        $request->setUserResolver(fn () => $target);

        $response = $next($request);
        $response->headers->set('X-Acting-As', (string) $target->id);

        return $response;
    }
}
