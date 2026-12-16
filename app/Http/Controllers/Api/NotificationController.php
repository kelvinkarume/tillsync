<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Support\DateRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $query = $request->user()->notifications()->where('data->business_id', $business->id);
        $unreadCount = (clone $query)->whereNull('read_at')->count();
        [$start, $end] = DateRange::forBusiness($request, $business);
        $notifications = (clone $query)->whereBetween('created_at', [$start, $end])->latest()->paginate(20);
        $filteredUnreadCount = (clone $query)->whereBetween('created_at', [$start, $end])->whereNull('read_at')->count();

        return response()->json([
            'data' => $notifications->getCollection()->map(fn ($notification) => [
                'id' => $notification->id,
                'event' => $notification->data['event'] ?? null,
                'title' => $notification->data['title'] ?? 'Business update',
                'message' => $notification->data['message'] ?? '',
                'subject_type' => $notification->data['subject_type'] ?? null,
                'subject_id' => $notification->data['subject_id'] ?? null,
                'read_at' => $notification->read_at?->toIso8601String(),
                'created_at' => $notification->created_at?->timezone($business->timezone)->toIso8601String(),
            ]),
            'meta' => [
                'unread_count' => $unreadCount,
                'filtered_unread_count' => $filteredUnreadCount,
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'total' => $notifications->total(),
            ],
        ]);
    }

    public function markRead(Request $request, string $businessId, string $notification): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        [$start, $end] = DateRange::forBusiness($request, $business);
        $item = $request->user()->notifications()
            ->whereKey($notification)
            ->where('data->business_id', $business->id)
            ->whereBetween('created_at', [$start, $end])
            ->firstOrFail();
        if ($item->read_at === null) {
            $item->markAsRead();
        }

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        [$start, $end] = DateRange::forBusiness($request, $business);
        $updated = $request->user()->unreadNotifications()
            ->where('data->business_id', $business->id)
            ->whereBetween('created_at', [$start, $end])
            ->update(['read_at' => now()]);
        $unreadCount = $request->user()->unreadNotifications()->where('data->business_id', $business->id)->count();

        return response()->json(['message' => 'Notifications marked as read.', 'data' => ['updated' => $updated, 'unread_count' => $unreadCount]]);
    }
}
