<?php

namespace App\Http\Middleware;

use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessMembership
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $routeBusiness = $request->route('business');
        $businessId = $routeBusiness instanceof Business
            ? $routeBusiness->getKey()
            : ($routeBusiness ?: ($request->hasSession() ? $request->session()->get('active_business_id') : null));

        if (! $businessId && $request->hasSession()) {
            $businessId = $user->businesses()->value('businesses.id');
            $request->session()->put('active_business_id', $businessId);
        }

        $business = $businessId ? $user->businesses()->whereKey($businessId)->first() : null;

        if (! $business && ! $routeBusiness && $request->hasSession()) {
            $business = $user->businesses()->first();
            $businessId = $business?->id;
        }

        if (! $business) {
            abort(404, 'Business not found.');
        }

        if ($request->hasSession()) {
            $request->session()->put('active_business_id', $business->id);
        }

        $request->attributes->set('currentBusiness', $business);

        return $next($request);
    }
}
