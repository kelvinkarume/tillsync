<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BusinessReviewController extends Controller
{
    public function dashboard(Request $request): View
    {
        [$start, $end] = DateRange::forTimezone($request, (string) config('app.timezone'));
        $businessQuery = Business::query()->whereBetween('created_at', [$start, $end]);
        $statusCounts = (clone $businessQuery)
            ->selectRaw('approval_status, COUNT(*) as aggregate')
            ->groupBy('approval_status')
            ->pluck('aggregate', 'approval_status');
        $totalBusinesses = (int) $statusCounts->sum();
        $pendingCount = (int) ($statusCounts['pending'] ?? 0);
        $approvedCount = (int) ($statusCounts['approved'] ?? 0);
        $rejectedCount = (int) ($statusCounts['rejected'] ?? 0);
        $totalUsers = User::query()->whereBetween('created_at', [$start, $end])->count();
        $totalTransactions = FinancialTransaction::query()->whereDoesntHave('correction')->where('status', '<>', 'duplicate')->whereBetween('occurred_at', [$start, $end])->count();
        $matchedTransactions = FinancialTransaction::query()->whereDoesntHave('correction')->where('status', 'matched')->whereBetween('occurred_at', [$start, $end])->count();
        $attentionTransactions = FinancialTransaction::query()->whereDoesntHave('correction')->whereIn('status', ['unmatched', 'review'])->whereBetween('occurred_at', [$start, $end])->count();

        $range = $request->query('range', 'day');
        $selectedRangeLabel = match ($range) {
            'month' => 'month',
            'year' => 'year',
            default => 'day',
        };
        $driver = DB::connection()->getDriverName();
        $monthBucket = match ($driver) {
            'sqlite' => "strftime('%Y-%m', created_at)",
            'pgsql' => "TO_CHAR(created_at, 'YYYY-MM')",
            default => "DATE_FORMAT(created_at, '%Y-%m')",
        };
        $hourBucket = match ($driver) {
            'sqlite' => "CAST(strftime('%H', created_at) AS INTEGER)",
            'pgsql' => 'EXTRACT(HOUR FROM created_at)',
            default => 'HOUR(created_at)',
        };
        $bucketExpression = $range === 'day'
            ? $hourBucket
            : ($range === 'year'
                ? $monthBucket
                : 'DATE(created_at)');
        $registrationCounts = (clone $businessQuery)
            ->selectRaw($bucketExpression.' as bucket, COUNT(*) as aggregate')
            ->groupBy('bucket')->pluck('aggregate', 'bucket');
        $registrations = match ($range) {
            'day' => collect(range(0, CarbonImmutable::now((string) config('app.timezone'))->hour))->map(fn (int $hour) => [
                'label' => CarbonImmutable::createFromTime($hour, 0, 0, (string) config('app.timezone'))->format('g A'),
                'count' => (int) ($registrationCounts[(string) $hour] ?? $registrationCounts[$hour] ?? 0),
            ]),
            'month' => collect(range(1, CarbonImmutable::now((string) config('app.timezone'))->day))->map(fn (int $day) => [
                'label' => (string) $day,
                'count' => (int) ($registrationCounts[$start->addDays($day - 1)->toDateString()] ?? 0),
            ]),
            default => collect(range(1, CarbonImmutable::now((string) config('app.timezone'))->month))->map(fn (int $month) => [
                'label' => $start->setMonth($month)->format('M'),
                'count' => (int) ($registrationCounts[$start->setMonth($month)->format('Y-m')] ?? 0),
            ]),
        };
        $maxRegistrations = max(1, (int) $registrations->max('count'));
        $approvalTotal = max(1, $totalBusinesses);
        $approvedStop = round($approvedCount / $approvalTotal * 100, 2);
        $pendingStop = round(($approvedCount + $pendingCount) / $approvalTotal * 100, 2);
        $approvalChartStyle = $totalBusinesses === 0
            ? 'background: conic-gradient(#e7eeea 0 100%);'
            : "background: conic-gradient(#168b70 0 {$approvedStop}%, #e8b66e {$approvedStop}% {$pendingStop}%, #d98a78 {$pendingStop}% 100%);";
        $pendingBusinesses = (clone $businessQuery)
            ->where('approval_status', 'pending')
            ->with(['users' => fn ($query) => $query->wherePivot('role', 'owner')])
            ->oldest()
            ->limit(5)
            ->get();

        return view('admin.dashboard', compact(
            'totalBusinesses', 'pendingCount', 'approvedCount', 'rejectedCount', 'totalUsers',
            'totalTransactions', 'matchedTransactions', 'attentionTransactions',
            'registrations', 'maxRegistrations', 'approvalChartStyle', 'pendingBusinesses',
            'selectedRangeLabel',
        ));
    }

    public function index(Request $request): View
    {
        [$start, $end] = DateRange::forTimezone($request, (string) config('app.timezone'));
        $businesses = Business::query()
            ->where('approval_status', 'pending')
            ->whereBetween('created_at', [$start, $end])
            ->with(['users' => fn ($query) => $query->wherePivot('role', 'owner')])
            ->oldest()
            ->paginate(25);

        return view('admin.business-reviews', ['businesses' => $businesses, 'pendingCount' => Business::query()->where('approval_status', 'pending')->count()]);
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
