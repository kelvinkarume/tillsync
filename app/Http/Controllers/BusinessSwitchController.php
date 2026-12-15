<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BusinessSwitchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate(['business_id' => ['required', 'integer']]);
        $business = $request->user()->businesses()->whereKey($validated['business_id'])->first();
        abort_unless($business, 404, 'Business not found.');

        $request->session()->put('active_business_id', $business->id);

        return redirect()->route('dashboard');
    }
}
