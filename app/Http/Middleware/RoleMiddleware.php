<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $admin = $request->user();

        if (! $admin || ! $admin->is_active) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $admin->loadMissing('role');
        $adminRole = $admin->role?->name;

        if (! $adminRole || ! in_array($adminRole, $roles, true)) {
            return response()->json(['message' => 'Forbidden. Anda tidak memiliki hak akses untuk operasi ini.'], 403);
        }

        return $next($request);
    }
}
