<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** People never see the trap field; bots fill it in. They get a normal-looking answer. */
class SpamGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if (filled($request->input('fax_number'))) {
            return response()->json(['message' => 'Thank you.', 'id' => 0], 201);
        }

        return $next($request);
    }
}
