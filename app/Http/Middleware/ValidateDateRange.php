<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateDateRange
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->query->has('range')) {
            $request->validate(['range' => ['required', 'in:day,month,year']]);
        }

        return $next($request);
    }
}
