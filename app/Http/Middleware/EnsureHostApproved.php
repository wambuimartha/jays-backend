<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHostApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Staff has access
        if ($user->isStaff()) {
            return $next($request);
        }

        if (!$user->isApproved()) {
            return response()->json([
                'message' => 'Access restricted. This section unlocks upon approval of your host application.',
                'access_level' => $user->access_level,
            ], 403);
        }

        return $next($request);
    }
}
