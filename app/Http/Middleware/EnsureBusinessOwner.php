<?php

namespace App\Http\Middleware;

use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $business = Business::query()->findOrFail($request->route('business'));
        $membership = $business->users()->whereKey($request->user()->id)->first();

        abort_unless($membership?->pivot?->role === 'owner', 403, 'Only the business owner can view subscription details.');

        $request->attributes->set('currentBusiness', $business);

        return $next($request);
    }
}
