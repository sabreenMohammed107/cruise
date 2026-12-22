<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * An agent's figures, the same in Admin → Agents → View and in the agent portal's reports (/agent/reports).
 * Cancelled bookings are counted but left out of the money: original price, commission (agent_discount_total, taken
 * off the price at booking, nothing is paid out), promo code, net (grand_total, what the agent pays), paid and due.
 */
class AgentStatement
{
    /**
     * @param  Collection<int, Booking>  $bookings
     * @return array{count: int, cancelled: int, original: float, commission: float, promo: float, net: float, paid: float, due: float}
     */
    public static function totals(Collection $bookings): array
    {
        $live = $bookings->where('status', '!=', BookingStatus::Cancelled);
        $sum = fn (callable $amount) => round((float) $live->sum($amount), 2);

        return [
            'count' => $live->count(),
            'cancelled' => $bookings->count() - $live->count(),
            'original' => $sum(fn (Booking $b) => $b->fare_total + $b->agent_discount_total),
            'commission' => $sum(fn (Booking $b) => $b->agent_discount_total),
            'promo' => $sum(fn (Booking $b) => $b->discount_total),
            'net' => $sum(fn (Booking $b) => $b->grand_total),
            'paid' => $sum(fn (Booking $b) => $b->amount_paid),
            'due' => $sum(fn (Booking $b) => $b->amountDue()),
        ];
    }

    /**
     * Month by month, for the agent portal's chart (agent/partials/month-chart): the bookings made in each month
     * (confirmed_at) from $from to $to, both included, months with no bookings too. Per month: what is paid and what
     * is still to pay on the active bookings, and the value of the cancelled ones; the bookings made.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return array{keys: list<string>, labels: list<string>, paid: list<float>, due: list<float>, cancelled: list<float>, bookings: list<int>}
     */
    public static function monthly(Collection $bookings, CarbonInterface $from, CarbonInterface $to): array
    {
        $byMonth = $bookings->groupBy(fn (Booking $b) => $b->confirmed_at?->format('Y-m'));
        $series = ['keys' => [], 'labels' => [], 'paid' => [], 'due' => [], 'cancelled' => [], 'bookings' => []];

        for ($month = CarbonImmutable::instance($from)->startOfMonth(); $month->lte($to); $month = $month->addMonthNoOverflow()) {
            $rows = $byMonth[$month->format('Y-m')] ?? collect();
            $live = $rows->where('status', '!=', BookingStatus::Cancelled);
            $series['keys'][] = $month->format('Y-m');
            $series['labels'][] = $month->locale(app()->getLocale())->translatedFormat('M Y');
            $series['paid'][] = round((float) $live->sum(fn (Booking $b) => $b->amount_paid), 2);
            $series['due'][] = round((float) $live->sum(fn (Booking $b) => $b->amountDue()), 2);
            $series['cancelled'][] = round((float) $rows->where('status', BookingStatus::Cancelled)->sum(fn (Booking $b) => $b->grand_total), 2);
            $series['bookings'][] = $rows->count();
        }

        return $series;
    }

    /**
     * How many bookings are at each stage (Booking::stage()): new (nothing paid yet), part_paid, confirmed (paid in
     * full) and cancelled.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return array<string, int>
     */
    public static function stages(Collection $bookings): array
    {
        $counts = $bookings->countBy(fn (Booking $b) => $b->stage());

        return collect(Booking::STAGES)->mapWithKeys(fn (string $stage) => [$stage => (int) ($counts[$stage] ?? 0)])->all();
    }
}
