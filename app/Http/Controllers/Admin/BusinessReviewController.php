<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\FinancialTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BusinessReviewController extends Controller
{
    public function dashboard(): View
    {
        $statusCounts = Business::query()
            ->selectRaw('approval_status, COUNT(*) as aggregate')
            ->groupBy('approval_status')
            ->pluck('aggregate', 'approval_status');
        $totalBusinesses = (int) $statusCounts->sum();
        $pendingCount = (int) ($statusCounts['pending'] ?? 0);
        $approvedCount = (int) ($statusCounts['approved'] ?? 0);
        $rejectedCount = (int) ($statusCounts['rejected'] ?? 0);
        $totalUsers = User::query()->count();
        $totalTransactions = FinancialTransaction::query()->whereDoesntHave('correction')->where('status', '<>', 'duplicate')->count();
        $matchedTransactions = FinancialTransaction::query()->whereDoesntHave('correction')->where('status', 'matched')->count();
        $attentionTransactions = FinancialTransaction::query()->whereDoesntHave('correction')->whereIn('status', ['unmatched', 'review'])->count();

        $start = CarbonImmutable::now()->startOfMonth()->subMonths(5);
        $monthExpression = match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', created_at)",
            'pgsql' => "TO_CHAR(created_at, 'YYYY-MM')",
            default => "DATE_FORMAT(created_at, '%Y-%m')",
        };
        $monthlyCounts = Business::query()
            ->where('created_at', '>=', $start)
            ->selectRaw($monthExpression.' as month, COUNT(*) as aggregate')
            ->groupBy('month')
            ->pluck('aggregate', 'month');
        $registrations = collect(range(0, 5))->map(function (int $offset) use ($start, $monthlyCounts) {
            $month = $start->addMonths($offset);

            return ['label' => $month->format('M'), 'count' => (int) ($monthlyCounts[$month->format('Y-m')] ?? 0)];
        });
        $maxRegistrations = max(1, (int) $registrations->max('count'));
        $approvalTotal = max(1, $totalBusinesses);
        $approvedStop = round($approvedCount / $approvalTotal * 100, 2);
        $pendingStop = round(($approvedCount + $pendingCount) / $approvalTotal * 100, 2);
        $approvalChartStyle = $totalBusinesses === 0
            ? 'background: conic-gradient(#e7eeea 0 100%);'
            : "background: conic-gradient(#168b70 0 {$approvedStop}%, #e8b66e {$approvedStop}% {$pendingStop}%, #d98a78 {$pendingStop}% 100%);";
        $pendingBusinesses = Business::query()
            ->where('approval_status', 'pending')
            ->with(['users' => fn ($query) => $query->wherePivot('role', 'owner')])
            ->oldest()
            ->limit(5)
            ->get();

        return view('admin.dashboard', compact(
            'totalBusinesses', 'pendingCount', 'approvedCount', 'rejectedCount', 'totalUsers',
            'totalTransactions', 'matchedTransactions', 'attentionTransactions',
            'registrations', 'maxRegistrations', 'approvalChartStyle', 'pendingBusinesses',
        ));
    }

    public function index(): View
    {
        $businesses = Business::query()
            ->where('approval_status', 'pending')
            ->with(['users' => fn ($query) => $query->wherePivot('role', 'owner')])
            ->oldest()
            ->paginate(25);

        return view('admin.business-reviews', ['businesses' => $businesses, 'pendingCount' => $businesses->total()]);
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
