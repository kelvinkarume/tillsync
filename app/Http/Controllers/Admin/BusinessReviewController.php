<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BusinessReviewController extends Controller
{
    public function index(): View
    {
        $businesses = Business::query()
            ->where('approval_status', 'pending')
            ->with(['users' => fn ($query) => $query->wherePivot('role', 'owner')])
            ->oldest()
            ->paginate(25);

        return view('admin.business-reviews', compact('businesses'));
    }

    public function update(Request $request, string $business): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:2000', 'required_if:decision,rejected'],
        ]);

        DB::transaction(function () use ($request, $business, $validated): void {
            $record = Business::query()->whereKey($business)->lockForUpdate()->firstOrFail();
            abort_unless($record->approval_status === 'pending', 409, 'This business has already been reviewed.');

            $before = ['approval_status' => $record->approval_status];
            $record->update([
                'approval_status' => $validated['decision'],
                'review_note' => $validated['review_note'] ?? null,
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
            ]);

            AuditLog::create([
                'business_id' => $record->id,
                'actor_id' => $request->user()->id,
                'event' => 'business.'.$validated['decision'],
                'subject_type' => Business::class,
                'subject_id' => $record->id,
                'before_state' => $before,
                'after_state' => ['approval_status' => $record->approval_status, 'review_note' => $record->review_note],
                'reason' => 'Platform administrator reviewed the business application.',
            ]);
        });

        return back()->with('status', 'Business application '.$validated['decision'].'.');
    }
}
