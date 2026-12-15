<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $business = $request->attributes->get('currentBusiness');

        if ($business?->approval_status !== 'approved') {
            if ($request->expectsJson()) {
                $status = $business?->approval_status === 'rejected' ? 403 : 423;

                return response()->json([
                    'message' => $business?->approval_status === 'rejected'
                        ? 'This business application was declined. Contact TillSync support for help.'
                        : 'This business account is under review and is not available yet.',
                    'code' => 'business_'.($business?->approval_status ?? 'pending'),
                ], $status);
            }

            return redirect()->route('account.review');
        }

        return $next($request);
    }
}
