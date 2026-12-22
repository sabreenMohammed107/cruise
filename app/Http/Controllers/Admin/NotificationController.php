<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Notifications\BookingAssignedNotification;
use App\Notifications\ContactMessageAssignedNotification;
use App\Notifications\NewBookingCreatedNotification;
use App\Notifications\ReconfirmRequestedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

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

    /** The tabs of the history page: what each one shows. */
    public const FILTERS = [
        'all' => 'All',
        'unread' => 'Unread',
        'new_booking' => 'New bookings',
        'booking_assigned' => 'Bookings assigned to me',
        'contact_message_assigned' => 'Messages assigned to me',
        'reconfirm_requested' => 'Reconfirm requests',
    ];

    /**
     * Every notification of the signed-in staff member, 25 a page, newest first ("View all" in the bell). Read ones
     * older than config cruise.notifications_keep_days are deleted every night (notifications:prune).
     */
    public function history(Request $request): View
    {
        $filter = $request->validate(['show' => ['nullable', Rule::in(array_keys(self::FILTERS))]])['show'] ?? 'all';
        $user = $request->user('admin');
        $scoped = fn (string $f) => match ($f) {
            'unread' => $user->unreadNotifications(),
            'new_booking' => $user->notifications()->where('type', NewBookingCreatedNotification::class),
            'booking_assigned' => $user->notifications()->where('type', BookingAssignedNotification::class),
            'contact_message_assigned' => $user->notifications()->where('type', ContactMessageAssignedNotification::class),
            'reconfirm_requested' => $user->notifications()->where('type', ReconfirmRequestedNotification::class),
            default => $user->notifications(),
        };

        return view('admin.notifications.index', [
            'notifications' => $scoped($filter)->paginate(25)->withQueryString(),
            'filter' => $filter,
            'counts' => collect(self::FILTERS)->map(fn ($label, $f) => $scoped($f)->count()),
            'unread' => $user->unreadNotifications()->count(),
            'keepDays' => (int) config('cruise.notifications_keep_days'),
        ]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $request->user('admin')->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return response()->json(['unread_count' => $request->user('admin')->unreadNotifications()->count()]);
    }

    /** JSON for the bell; the history page's form gets a redirect back. */
    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $marked = $request->user('admin')->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson()
            ? response()->json(['unread_count' => 0])
            : back()->with('status', $marked === 1 ? '1 notification marked as read.' : "{$marked} notifications marked as read.");
    }
}
