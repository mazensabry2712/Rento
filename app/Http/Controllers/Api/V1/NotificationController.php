<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\DatabaseNotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    /**
     * List notifications belonging to the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'is_read' => ['sometimes', Rule::in(['0', '1', 0, 1])],
        ]);

        $query = $request->user()
            ->notifications()
            ->when(
                array_key_exists('is_read', $validated),
                fn ($query) => $validated['is_read'] == '1'
                    ? $query->whereNotNull('read_at')
                    : $query->whereNull('read_at'),
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $notifications = $query->paginate(20)->withQueryString();

        return response()->json([
            'success' => true,
            'unread_count' => $request->user()->unreadNotifications()->count(),
            'data' => DatabaseNotificationResource::collection($notifications->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
            ],
        ]);
    }

    /**
     * Mark one notification as read, scoped to the authenticated user.
     */
    public function markRead(Request $request, string $notification): JsonResponse
    {
        $record = $request->user()
            ->notifications()
            ->whereKey($notification)
            ->firstOrFail();

        $record->markAsRead();

        return response()->json([
            'success' => true,
            'message' => 'Notification marked as read.',
            'data' => [
                'id' => $record->id,
                'is_read' => true,
            ],
        ]);
    }

    /**
     * Mark all unread notifications belonging to the authenticated user as read.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $request->user()
            ->unreadNotifications()
            ->update(['read_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'All notifications marked as read.',
            'data' => [
                'updated_count' => $updated,
                'unread_count' => 0,
            ],
        ]);
    }
}
