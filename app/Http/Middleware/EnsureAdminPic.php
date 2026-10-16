<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPic
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdminPic()) {
            return response()->json([
                'message' => 'Hanya Admin PIC yang dapat melakukan aksi ini.',
            ], 403);
        }

        return $next($request);
    }
}
