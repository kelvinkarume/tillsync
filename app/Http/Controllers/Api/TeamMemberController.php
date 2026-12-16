<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Support\DateRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TeamMemberController extends Controller
{
    private const ROLES = ['manager', 'accountant', 'cashier'];

    public function index(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        [$start, $end] = DateRange::forBusiness($request, $business);
        $members = $business->users()->wherePivotBetween('created_at', [$start, $end])->orderBy('users.name')->get(['users.id', 'users.name', 'users.email']);

        return response()->json(['data' => $members->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->pivot->role,
            'joined_at' => $user->pivot->created_at,
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255', 'exists:users,email'],
            'role' => ['required', Rule::in(self::ROLES)],
        ]);
        if ($request->user()->businesses()->whereKey($business->id)->value('business_user.role') === 'manager'
            && $validated['role'] === 'manager') {
            return response()->json(['message' => 'Only an owner can assign the manager role.'], 403);
        }

        $member = User::query()->where('email', $validated['email'])->firstOrFail();
        if ($business->users()->whereKey($member->id)->exists()) {
            return response()->json(['message' => 'This user is already a member of the business.'], 409);
        }

        DB::transaction(function () use ($request, $business, $member, $validated) {
            $business->users()->attach($member, ['role' => $validated['role']]);
            $this->audit($request, $business, $member, 'team_member.added', null, ['role' => $validated['role']]);
        });

        return response()->json(['data' => [
            'id' => $member->id, 'name' => $member->name, 'email' => $member->email,
            'role' => $validated['role'], 'joined_at' => now()->toIso8601String(),
        ]], 201);
    }

    public function update(Request $request, string $businessId, User $user): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $membership = $business->users()->whereKey($user->id)->first();
        abort_unless($membership, 404, 'Team member not found.');
        if ($membership->pivot->role === 'owner') {
            return response()->json(['message' => 'Owner access cannot be changed here.'], 409);
        }
        $validated = $request->validate(['role' => ['required', Rule::in(self::ROLES)]]);
        if ($request->user()->businesses()->whereKey($business->id)->value('business_user.role') === 'manager'
            && $validated['role'] === 'manager') {
            return response()->json(['message' => 'Only an owner can assign the manager role.'], 403);
        }

        $oldRole = $membership->pivot->role;
        DB::transaction(function () use ($request, $business, $user, $oldRole, $validated) {
            $business->users()->updateExistingPivot($user->id, ['role' => $validated['role']]);
            $this->audit($request, $business, $user, 'team_member.role_updated', ['role' => $oldRole], ['role' => $validated['role']]);
        });

        return response()->json(['data' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $validated['role']]]);
    }

    public function destroy(Request $request, string $businessId, User $user): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $member = $business->users()->whereKey($user->id)->first();
        abort_unless($member, 404, 'Team member not found.');
        if ($member->pivot->role === 'owner') {
            return response()->json(['message' => 'Owner access cannot be removed here.'], 409);
        }
        $role = $member->pivot->role;

        DB::transaction(function () use ($request, $business, $user, $role) {
            $business->users()->detach($user->id);
            $this->audit($request, $business, $user, 'team_member.removed', ['role' => $role], null);
        });

        return response()->json(['message' => 'Team member removed.']);
    }

    private function audit(Request $request, Business $business, User $member, string $event, ?array $before, ?array $after): void
    {
        AuditLog::create([
            'business_id' => $business->id,
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => User::class,
            'subject_id' => $member->id,
            'before_state' => $before,
            'after_state' => $after,
            'reason' => 'Team membership managed by a business owner or manager.',
        ]);
    }
}
