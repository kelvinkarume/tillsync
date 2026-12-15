<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class AuditLogController extends Controller
{
    private const EVENTS = [
        'transaction.auto_matched', 'transaction.flagged_for_review', 'transaction.manually_matched',
        'expense.recorded', 'daily_closing.recorded', 'financial_record.voided', 'team_member.added',
        'team_member.role_updated', 'team_member.removed', 'team_invitation.sent', 'team_invitation.revoked', 'team_invitation.accepted',
    ];

    public function index(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate([
            'event' => ['nullable', Rule::in(self::EVENTS)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        if (! empty($validated['from']) && ! empty($validated['to']) && $validated['to'] < $validated['from']) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }
        $query = $business->auditLogs()->with('actor:id,name');
        if (! empty($validated['event'])) {
            $query->where('event', $validated['event']);
        }
        if (! empty($validated['from'])) {
            $query->whereDate('created_at', '>=', $validated['from']);
        }
        if (! empty($validated['to'])) {
            $query->whereDate('created_at', '<=', $validated['to']);
        }
        $entries = $query->orderByDesc('id')->paginate(25)->through(fn ($entry) => [
            'id' => $entry->id,
            'event' => $entry->event,
            'actor_name' => $entry->actor?->name ?? 'System',
            'subject_type' => class_basename($entry->subject_type),
            'subject_id' => $entry->subject_id,
            'before_state' => $entry->before_state,
            'after_state' => $entry->after_state,
            'reason' => $entry->reason,
            'created_at' => $entry->created_at?->timezone($business->timezone)->toIso8601String(),
        ]);

        return response()->json([
            'data' => $entries->items(),
            'meta' => [
                'current_page' => $entries->currentPage(),
                'last_page' => $entries->lastPage(),
                'total' => $entries->total(),
            ],
            'filters' => ['events' => self::EVENTS],
        ]);
    }
}
