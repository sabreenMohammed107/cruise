<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\Sailing;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Admins and supervisors see every booking (but the super admin's test accounts' ones, App\Support\TestAccounts); a seller sees the figures and lists for the bookings assigned to them. */
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $bookings = fn () => Booking::query()->visibleTo($user)->when($user->isSeller(), fn ($q) => $q->where('seller_id', $user->id));

        $confirmed = $bookings()->where('status', BookingStatus::Confirmed);
        $awaiting = $bookings()->awaitingPayment();
        // Contact messages assigned to me (step 61), for every staff member: how many, and how many still unread
        $myMessages = fn () => ContactMessage::where('assigned_to', $user->id);

        return view('admin.dashboard', [
            'stats' => [
                'newThisWeek' => (clone $confirmed)->where('confirmed_at', '>=', now()->subDays(7))->count(),
                'awaitingCount' => (clone $awaiting)->count(),
                'outstanding' => (float) (clone $awaiting)->selectRaw('SUM(grand_total - amount_paid) as due')->value('due'),
                'collectedThisMonth' => (float) (clone $confirmed)->where('paid_at', '>=', now()->startOfMonth())->sum('amount_paid'),
            ],
            'myMessages' => [
                'total' => $myMessages()->count(),
                'unread' => $myMessages()->unread()->count(),
                // Admins and supervisors see everyone's messages: the link opens the "Assigned to me" filter
                'url' => route('admin.contact-messages.index', $user->can('assign-contact-messages') ? ['assigned' => 'me'] : []),
            ],
            'awaiting' => $awaiting->with(['sailing.cruise', 'cabinCategory', 'cabins.cabinCategory', 'seller'])->oldest('confirmed_at')->limit(10)->get(),
            'recent' => $bookings()->with(['sailing.cruise', 'cabinCategory', 'cabins.cabinCategory', 'seller'])->latest('confirmed_at')->limit(8)->get(),
            // Sailings (and their price screens) are for admins and supervisors
            'sailings' => $user->can('manage-content') ? Sailing::upcoming()->with('cruise')
                ->whereHas('cruise', fn ($q) => $q->withoutTrashed())
                ->withCount(['bookings as booked_count' => fn ($q) => $q->visibleTo($user)->where('status', BookingStatus::Confirmed)])
                ->withSum(['bookings as adults_sum' => fn ($q) => $q->visibleTo($user)->where('status', BookingStatus::Confirmed)], 'adults')
                ->withSum(['bookings as children_sum' => fn ($q) => $q->visibleTo($user)->where('status', BookingStatus::Confirmed)], 'children')
                ->withSum(['bookings as infants_sum' => fn ($q) => $q->visibleTo($user)->where('status', BookingStatus::Confirmed)], 'infants')
                ->orderBy('departure_date')->limit(6)->get() : null,
        ]);
    }
}
