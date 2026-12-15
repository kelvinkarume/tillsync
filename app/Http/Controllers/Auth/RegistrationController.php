<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\SubscriptionPlan;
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
            $user->forceFill([
                'is_platform_admin' => in_array(strtolower($validated['email']), config('tillsync.admin_emails', []), true),
            ])->save();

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

            $trialPlan = SubscriptionPlan::query()->where('key', 'trial')->where('is_active', true)->firstOrFail();
            $business->subscription()->create([
                'plan_key' => $trialPlan->key,
                'status' => 'trial',
                'started_at' => now($business->timezone),
                'trial_ends_at' => now($business->timezone)->addDays($trialPlan->trial_days),
            ]);

            $business->users()->attach($user, ['role' => 'owner']);

            return $user;
        });

        auth()->login($user);
        $request->session()->regenerate();
        $request->session()->put('active_business_id', $user->businesses()->value('businesses.id'));
        if ($user->is_platform_admin) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $user->is_platform_admin
            ? redirect()->route('admin.index')
            : redirect()->route('account.review');
    }
}
