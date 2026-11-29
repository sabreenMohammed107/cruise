<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The bell in the admin panel's top bar (layouts/admin + public/assets/js/admin-notifications.js), for every staff
 * member, sellers too. Each person only ever reads and marks their own notifications: everything goes through
 * $request->user('admin')->notifications(), so another person's id is a 404.
 */
class NotificationController extends Controller
{
    /** How many the dropdown lists (newest first). */
    public const LATEST = 15;

    /** { unread_count, items: [...] }, polled every 15 seconds by the panel. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('admin');

        return response()->json([
            'unread_count' => $user->unreadNotifications()->count(),
            'items' => $user->notifications()->limit(self::LATEST)->get()->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'type' => $n->data['type'] ?? null,
                'message' => $n->data['message'] ?? '',
                'url' => $n->data['url'] ?? null,
                'booking_reference' => $n->data['booking_reference'] ?? null,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
                'created_human' => $n->created_at?->diffForHumans(),
            ])->values(),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $request->user('admin')->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return response()->json(['unread_count' => $request->user('admin')->unreadNotifications()->count()]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user('admin')->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }
}
