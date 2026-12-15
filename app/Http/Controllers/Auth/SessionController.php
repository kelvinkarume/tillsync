<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Those credentials do not match our records.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $businessId = $request->user()->businesses()->value('businesses.id');

        if (! $businessId) {
            if (in_array(strtolower($request->user()->email), config('tillsync.admin_emails', []), true)) {
                return redirect()->route('admin.business-reviews.index');
            }

            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('register')->withErrors(['email' => 'This account is not connected to a business. Contact your business owner.']);
        }

        $request->session()->put('active_business_id', $businessId);

        if (in_array(strtolower($request->user()->email), config('tillsync.admin_emails', []), true)) {
            return redirect()->route('admin.business-reviews.index');
        }

        $business = $request->user()->businesses()->whereKey($businessId)->first();
        if ($business?->approval_status !== 'approved') {
            return redirect()->route('account.review');
        }

        $invitationToken = $request->input('invitation');
        if (is_string($invitationToken) && preg_match('/^[A-Za-z0-9]{64}$/', $invitationToken)) {
            return redirect()->route('invitations.show', ['token' => $invitationToken]);
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
