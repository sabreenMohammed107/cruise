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
 * Agent portal → Reports (/agent/reports): a summary of the signed-in agent's bookings in a period (by the date they
 * were made, confirmed_at, as the admin reports; all time by default). How many, at each stage (new = nothing paid
 * yet, part paid, confirmed = paid in full, cancelled), and the money without the cancelled ones: the same figures
 * as Admin → Agents → View (App\Services\AgentStatement). Then the same by cruise and by month. USD, as booked.
 */
class ReportController extends Controller
{
    /** Quick periods above the dates: key => [from, to] */
    private function presets(): array
    {
        $today = CarbonImmutable::today();

        return [
            'this_month' => [$today->startOfMonth(), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'this_year' => [$today->startOfYear(), $today],
        ];
    }

    public function __invoke(Request $request): View
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : null;
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'])->endOfDay() : null;

        $bookings = $request->user()->agentBookings()
            ->with('sailing.cruise')
            ->when($from, fn ($q) => $q->where('confirmed_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('confirmed_at', '<=', $to))
            ->get();

        // The chart: every month of the period (all time: from the first booking), at most the last 24
        $end = $to ? CarbonImmutable::instance($to) : CarbonImmutable::today();
        $start = $from ?? CarbonImmutable::instance($bookings->min('confirmed_at') ?? $end);
        $start = $start->max($end->startOfMonth()->subMonthsNoOverflow(23));

        return view('agent.reports', [
            'from' => $from,
            'to' => $to,
            'presets' => $this->presets(),
            'all' => $bookings->count(),
            'stages' => AgentStatement::stages($bookings),
            'totals' => AgentStatement::totals($bookings),
            'byCruise' => $this->rows($bookings->groupBy(fn (Booking $b) => $b->sailing?->cruise?->tr('name') ?? '—'))
                ->sortByDesc('net')->values(),
            'byMonth' => $this->rows($bookings->sortByDesc('confirmed_at')->groupBy(fn (Booking $b) => $b->confirmed_at?->format('Y-m') ?? '—'))
                ->map(fn (array $row) => ['label' => $row['label'] === '—' ? '—' : CarbonImmutable::createFromFormat('!Y-m', $row['label'])->locale(app()->getLocale())->translatedFormat('F Y')] + $row),
            'chart' => AgentStatement::monthly($bookings, $start, $end),
        ]);
    }

    /**
     * One row per group: bookings, cancelled, net, paid and due (without the cancelled ones).
     *
     * @param  Collection<string, Collection<int, Booking>>  $groups
     */
    private function rows(Collection $groups): Collection
    {
        return $groups->map(fn (Collection $rows, string $label) => [
            'label' => $label,
            'count' => $rows->count(),
            'cancelled' => $rows->where('status', BookingStatus::Cancelled)->count(),
        ] + array_intersect_key(AgentStatement::totals($rows), array_flip(['net', 'paid', 'due'])))->values();
    }
}
