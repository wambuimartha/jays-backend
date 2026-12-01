<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHostActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->isStaff()) {
            return $next($request);
        }

        if (!$user->isActive()) {
            return response()->json([
                'message' => 'Access restricted. This section unlocks after your homestay is activated.',
                'access_level' => $user->access_level,
                'status' => $user->status,
            ], 403);
        }

        return $next($request);
    }
}
