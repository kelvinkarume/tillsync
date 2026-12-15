<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BusinessInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

class TeamInvitationAcceptanceController extends Controller
{
    public function show(string $token): View
    {
        $invitation = $this->findInvitation($token);

        return view('auth.invitation', [
            'invitation' => $invitation->load('business'),
            'token' => $token,
            'existingAccount' => User::query()->whereRaw('LOWER(email) = ?', [Str::lower($invitation->email)])->exists(),
            'signedInUser' => auth()->user(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->findInvitation($token);
        $user = $request->user();

        if ($user && ! hash_equals(Str::lower($invitation->email), Str::lower($user->email))) {
            abort(403, 'Sign in with the email address this invitation was sent to.');
        }

        if (! $user && User::query()->whereRaw('LOWER(email) = ?', [Str::lower($invitation->email)])->exists()) {
            return redirect()->route('login')->with('status', 'Sign in using '.$invitation->email.', then open the invitation link again.');
        }

        $validated = $user ? [] : $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'terms' => ['accepted'],
        ]);

        [$acceptedUser, $business] = DB::transaction(function () use ($request, $user, $validated, $invitation) {
            $locked = BusinessInvitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->accepted_at || $locked->revoked_at || $locked->expires_at->isPast(), 404, 'This invitation is no longer valid.');
            $business = $locked->business()->lockForUpdate()->firstOrFail();
            $acceptedUser = $user ?? User::create([
                'name' => $validated['name'],
                'email' => Str::lower($locked->email),
                'password' => $validated['password'],
            ]);

            if (! $business->users()->whereKey($acceptedUser->id)->exists()) {
                $business->users()->attach($acceptedUser, ['role' => $locked->role]);
                AuditLog::create([
                    'business_id' => $business->id,
                    'actor_id' => $acceptedUser->id,
                    'event' => 'team_member.added',
                    'subject_type' => User::class,
                    'subject_id' => $acceptedUser->id,
                    'after_state' => ['role' => $locked->role],
                    'reason' => 'Business invitation accepted.',
                ]);
            }

            AuditLog::create([
                'business_id' => $business->id,
                'actor_id' => $acceptedUser->id,
                'event' => 'team_invitation.accepted',
                'subject_type' => BusinessInvitation::class,
                'subject_id' => $locked->id,
                'after_state' => ['user_id' => $acceptedUser->id, 'role' => $locked->role],
                'reason' => 'Invitee accepted the business invitation.',
            ]);

            $locked->forceFill(['accepted_at' => now()])->save();

            return [$acceptedUser, $business];
        });

        if (! $user) {
            Auth::login($acceptedUser);
            $request->session()->regenerate();
        }
        $request->session()->put('active_business_id', $business->id);
        if (! $acceptedUser->hasVerifiedEmail()) {
            try {
                $acceptedUser->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return redirect()->route('dashboard')->with('status', 'You joined '.$business->name.' on TillSync.');
    }

    private function findInvitation(string $token): BusinessInvitation
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{64}$/', $token), 404);

        return BusinessInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->firstOrFail();
    }
}
