<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\BusinessInvitationMail;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Support\DateRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class TeamInvitationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        [$start, $end] = DateRange::forBusiness($request, $business);
        $invitations = $business->invitations()
            ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())
            ->whereBetween('created_at', [$start, $end])
            ->with('invitedBy:id,name')->latest()->get()
            ->map(fn (BusinessInvitation $invite) => [
                'id' => $invite->id, 'email' => $invite->email, 'role' => $invite->role,
                'invited_by' => $invite->invitedBy?->name,
                'expires_at' => $invite->expires_at->timezone($business->timezone)->toIso8601String(),
                'created_at' => $invite->created_at->timezone($business->timezone)->toIso8601String(),
            ]);

        return response()->json(['data' => $invitations]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(['manager', 'accountant', 'cashier'])],
        ]);
        $email = strtolower($validated['email']);
        $actorRole = $request->user()->businesses()->whereKey($business->id)->value('business_user.role');
        if ($actorRole === 'manager' && $validated['role'] === 'manager') {
            return response()->json(['message' => 'Only an owner can invite a manager.'], 403);
        }
        if ($business->users()->whereRaw('LOWER(users.email) = ?', [$email])->exists()) {
            return response()->json(['message' => 'This user is already a member of the business.'], 409);
        }
        if ($business->invitations()->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->exists()) {
            return response()->json(['message' => 'There is already a pending invitation for this email.'], 409);
        }

        $token = Str::random(64);
        $invitation = DB::transaction(function () use ($request, $business, $email, $validated, $token) {
            $invitation = $business->invitations()->create([
                'invited_by' => $request->user()->id,
                'email' => $email,
                'role' => $validated['role'],
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
            ]);
            AuditLog::create([
                'business_id' => $business->id, 'actor_id' => $request->user()->id,
                'event' => 'team_invitation.sent', 'subject_type' => BusinessInvitation::class,
                'subject_id' => $invitation->id, 'after_state' => ['email' => $email, 'role' => $validated['role']],
                'reason' => 'A business member was invited by email.',
            ]);

            return $invitation;
        });
        $inviteUrl = route('invitations.show', ['token' => $token]);
        $emailSent = false;
        try {
            Mail::to($email)->send(new BusinessInvitationMail($invitation->load('business'), $inviteUrl));
            $emailSent = config('mail.default') !== 'log';
        } catch (Throwable $exception) {
            $emailSent = false;
            Log::warning('TillSync team invitation email could not be delivered.', [
                'business_id' => $business->id, 'invitation_id' => $invitation->id,
                'exception' => $exception::class,
            ]);
        }

        return response()->json(['data' => [
            'id' => $invitation->id, 'email' => $invitation->email, 'role' => $invitation->role,
            'expires_at' => $invitation->expires_at->timezone($business->timezone)->toIso8601String(),
            'invite_url' => $inviteUrl,
            'email_sent' => $emailSent,
        ]], 201);
    }

    public function destroy(Request $request, string $businessId, BusinessInvitation $invitation): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $scoped = $business->invitations()->whereKey($invitation->id)->firstOrFail();
        if ($scoped->accepted_at || $scoped->revoked_at) {
            return response()->json(['message' => 'This invitation is no longer pending.'], 409);
        }
        $scoped->forceFill(['revoked_at' => now()])->save();
        AuditLog::create([
            'business_id' => $business->id, 'actor_id' => $request->user()->id,
            'event' => 'team_invitation.revoked', 'subject_type' => BusinessInvitation::class,
            'subject_id' => $scoped->id, 'before_state' => ['email' => $scoped->email, 'role' => $scoped->role],
            'reason' => 'Pending business invitation was revoked.',
        ]);

        return response()->json(['message' => 'Invitation revoked.']);
    }
}
