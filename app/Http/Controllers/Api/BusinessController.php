<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BusinessController extends Controller
{
    public function index(Request $request): JsonResource
    {
        return JsonResource::collection($request->user()->businesses()
            ->select('businesses.id', 'businesses.name', 'businesses.slug', 'businesses.currency', 'businesses.timezone')
            ->get()
            ->map(fn ($business) => [
                'id' => $business->id,
                'name' => $business->name,
                'slug' => $business->slug,
                'currency' => $business->currency,
                'timezone' => $business->timezone,
                'role' => $business->pivot->role,
            ]));
    }
}
