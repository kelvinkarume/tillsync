<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

class RegistrationController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_if(is_string($request->input('website')) && trim($request->input('website')) !== '', 422);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'business_name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'terms' => ['accepted'],
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = \App\Models\User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            $baseSlug = Str::slug($validated['business_name']) ?: 'business';
            $slug = $baseSlug;
            $suffix = 2;
            while (Business::where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$suffix++;
            }

            $business = Business::create([
                'name' => $validated['business_name'],
                'slug' => $slug,
                'phone' => $validated['phone'] ?? null,
                'approval_status' => 'pending',
            ]);

            $business->subscription()->create([
                'plan_key' => 'trial',
                'status' => 'trial',
                'started_at' => now(),
                'trial_ends_at' => now()->addDays(max(0, (int) config('tillsync.trial_days', 14))),
            ]);

            $business->users()->attach($user, ['role' => 'owner']);

            return $user;
        });

        auth()->login($user);
        $request->session()->regenerate();
        $request->session()->put('active_business_id', $user->businesses()->value('businesses.id'));
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);
        }

        return in_array(strtolower($user->email), config('tillsync.admin_emails', []), true)
            ? redirect()->route('admin.business-reviews.index')
            : redirect()->route('account.review');
    }
}
