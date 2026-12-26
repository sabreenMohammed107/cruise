<?php

namespace App\Http\Controllers\Agent;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\AgentStatement;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Agent portal → Overview (/agent): the agent's dashboard. Figures for all time and this month (AgentStatement, as the
 * reports), the last 6 months as a chart, the bookings by stage, what needs doing (held unpaid, balance due, cancelled
 * for non-payment and not yet asked to reconfirm), the next departures and the latest bookings. USD, as booked.
 */
class DashboardController extends Controller
{
    /** Months in the chart, this one included. */
    public const MONTHS = 6;

    /** Rows in each list. */
    public const LIST = 5;

    public function __invoke(Request $request): View
    {
        $agent = $request->user();
        $bookings = $agent->agentBookings()->with(['sailing.cruise', 'travellers'])->latest()->get();
        $today = CarbonImmutable::today();
        $live = $bookings->where('status', '!=', BookingStatus::Cancelled);
        $thisMonth = $bookings->filter(fn (Booking $b) => $b->confirmed_at?->gte($today->startOfMonth()));

        return view('agent.dashboard', [
            'agent' => $agent,
            'count' => $bookings->count(),
            'totals' => AgentStatement::totals($bookings),
            'month' => ['count' => $thisMonth->count(), 'net' => AgentStatement::totals($thisMonth)['net']],
            'stages' => AgentStatement::stages($bookings),
            'chart' => AgentStatement::monthly($bookings, $today->subMonthsNoOverflow(self::MONTHS - 1)->startOfMonth(), $today),
            'todo' => $this->todo($bookings, $live, $today),
            'upcoming' => $live->filter(fn (Booking $b) => $b->sailing?->departure_date?->gte($today))
                ->sortBy(fn (Booking $b) => $b->sailing->departure_date)->take(self::LIST)->values(),
            'latest' => $bookings->take(self::LIST),
        ]);
    }

    /**
     * What needs the agent: bookings held with nothing paid (cancelled automatically when the hold ends), soonest
     * first; part paid with a balance, by its due date; cancelled for non-payment on a sailing still to come and not
     * yet asked to reconfirm (the booking page checks the rest: price, cabins).
     *
     * @return array{held: Collection, balance: Collection, reconfirm: Collection}
     */
    private function todo(Collection $bookings, Collection $live, CarbonImmutable $today): array
    {
        return [
            'held' => $live->filter(fn (Booking $b) => $b->holdForDisplay() !== null)
                ->sortBy(fn (Booking $b) => $b->hold_until)->take(self::LIST)->values(),
            'balance' => $live->filter(fn (Booking $b) => $b->stage() === 'part_paid')
                ->sortBy(fn (Booking $b) => $b->balance_due_date ?? $b->sailing?->departure_date)->take(self::LIST)->values(),
            'reconfirm' => $bookings->filter(fn (Booking $b) => $b->status === BookingStatus::Cancelled
                    && $b->cancel_reason === Booking::CANCELLED_UNPAID && ! $b->reconfirm_requested_at && ! $b->reconfirm_declined_at
                    && $b->sailing?->departure_date?->gt($today))
                ->take(self::LIST)->values(),
        ];
    }
}
