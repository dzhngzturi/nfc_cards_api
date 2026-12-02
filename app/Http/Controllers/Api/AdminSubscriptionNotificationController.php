<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSubscriptionNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'unread_only' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = SubscriptionNotification::query()
            ->where('channel', 'admin')
            ->where('scheduled_for', '<=', now())
            ->where('status', '!=', 'cancelled')
            ->with([
                'profile:id,user_id,full_name,company',
                'profile.user:id,name,email',
                'subscription:id,profile_id,plan,starts_at,ends_at',
            ]);

        if ($request->boolean('unread_only')) {
            $query->whereNull('read_at');
        }

        $notifications = $query
            ->orderByDesc('scheduled_for')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 20);

        return response()->json($notifications);
    }

    public function unreadCount(): JsonResponse
    {
        $count = SubscriptionNotification::query()
            ->where('channel', 'admin')
            ->where('scheduled_for', '<=', now())
            ->where('status', '!=', 'cancelled')
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'unread_count' => $count,
        ]);
    }

    public function markAsRead(
        Request $request,
        int $notification
    ): JsonResponse {
        $item = SubscriptionNotification::query()
            ->where('channel', 'admin')
            ->where('scheduled_for', '<=', now())
            ->where('status', '!=', 'cancelled')
            ->findOrFail($notification);

        SubscriptionNotification::query()
            ->whereKey($item->id)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'read_by' => $request->user()->id,
            ]);

        return response()->json([
            'message' => 'Известието е маркирано като прочетено.',
            'notification' => $item->fresh(),
        ]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $updated = SubscriptionNotification::query()
            ->where('channel', 'admin')
            ->where('scheduled_for', '<=', now())
            ->where('status', '!=', 'cancelled')
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'read_by' => $request->user()->id,
            ]);

        return response()->json([
            'message' => 'Всички известия са маркирани като прочетени.',
            'updated_count' => $updated,
        ]);
    }
}
