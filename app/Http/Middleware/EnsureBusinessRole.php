<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $business = $request->attributes->get('currentBusiness');
        $role = $business?->pivot?->role;

        if (! $role || ! in_array($role, $roles, true)) {
            abort(403, 'Your business role does not allow this action.');
        }

        return $next($request);
    }
}
