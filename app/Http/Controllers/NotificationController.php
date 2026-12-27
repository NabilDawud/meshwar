<?php

namespace App\Http\Controllers;

use App\Notifications\MishwarNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    /**
     * Get list of notifications and unread counter for authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['error' => 'غير مصرح'], 401);
        }

        $unreadCount = $user->unreadNotifications()->count();

        $perPage = $this->pageSize($request, 15);
        $paginated = $user->notifications()
            ->latest()
            ->paginate($perPage);

        $notifications = collect($paginated->items())->map(function ($n) {
            return [
                'id' => $n->id,
                'read' => $n->read(),
                'title' => $n->data['title'] ?? 'إشعار جديد',
                'message' => $n->data['message'] ?? '',
                'alert_text' => $n->data['alert_text'] ?? null,
                'type' => $n->data['type'] ?? 'general',
                'icon' => $this->drawing($n->data['icon'] ?? ''),
                'reaches_phone' => $n->data['reaches_phone'] ?? false,
                'action_url' => MishwarNotification::pathOnly($n->data['action_url'] ?? null),
                'time_ago' => $n->created_at->diffForHumans(),
                'created_at' => $n->created_at->toISOString(),
            ];
        });

        return response()->json([
            'ok' => true,
            'unread_count' => $unreadCount,
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'total' => $paginated->total(),
            'per_page' => $paginated->perPage(),
            'notifications' => $notifications,
        ]);
    }

    /**
     * Mark a specific notification as read.
     */
    public function markAsRead(string $id): JsonResponse
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['error' => 'غير مصرح'], 401);
        }

        $notification = $user->notifications()->where('id', $id)->first();

        if ($notification) {
            $notification->markAsRead();
        }

        return response()->json([
            'ok' => true,
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    /**
     * Mark all notifications as read for authenticated user.
     */
    public function markAllAsRead(): JsonResponse
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['error' => 'غير مصرح'], 401);
        }

        $user->unreadNotifications->markAsRead();

        return response()->json([
            'ok' => true,
            'unread_count' => 0,
        ]);
    }

    /**
     * Notifications from before the drawn icons still carry an emoji.
     */
    private function drawing(string $icon): string
    {
        return preg_match('/^[a-z]+$/', $icon) === 1 ? $icon : 'bell';
    }
}
