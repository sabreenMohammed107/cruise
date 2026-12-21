<?php

namespace App\Reports;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\Sailing;
use App\Models\User;
use App\Services\CurrencyService;
use App\Support\Xlsx;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Admin → Analytics: one page of charts over the sales, the money and the customers of a period, against the
 * comparison period (the shared ReportFilters). Its own page after the dashboard (Admin\AnalyticsController), not in
 * the reports list, but built like a report: same filters, same rules on who sees what, Print / PDF and Excel.
 *
 * The figures mean what they mean in the other reports, so the pages agree:
 *   net sales, outstanding   confirmed bookings sold (confirmed_at) in the period, as the Sales summary
 *   collected, refunded      payments and refunds received in the period, as the Payments ledger
 *   cancelled                bookings cancelled (cancelled_at) in the period
 *   customers new/returning  as the Customers report (CustomersReport::buyers)
 *   aging                    the Receivables report's open balances at the end of the period, in 30-day bands
 *
 * Amounts are USD, as stored; in EGP (?currency=egp) every amount is converted at the rate of its own day: a booking
 * the guest saw in EGP at the rate it kept, any other booking or payment at the EGP rate of that day
 * (self::dailyRates). The figures are cached for a few minutes per viewer and filters; ?fresh=1 recomputes them.
 */
final class AnalyticsReport extends Report
{
    public const CACHE_SECONDS = 600;

    /** Days since the booking was sold, for the unpaid aging chart: [label, from, to] (null: no end). */
    public const AGING = [
        ['0 – 30 days', 0, 30],
        ['31 – 60 days', 31, 60],
        ['61 – 90 days', 61, 90],
        ['More than 90 days', 91, null],
    ];

    /** Payment status chart: label => the bookings.payment_status values it covers. */
    public const STATUSES = [
        'Paid in full' => [PaymentStatus::Paid],
        'Partly paid' => [PaymentStatus::Partial, PaymentStatus::DepositPaid],
        'Unpaid' => [PaymentStatus::Unpaid],
        'Overdue' => [PaymentStatus::Overdue],
    ];

    /** Heatmap rows, the week as it runs in Egypt and the Gulf: Carbon's dayOfWeek (0 = Sunday) in this order. */
    public const WEEK = [6 => 'Sat', 0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri'];

    /** Cruises shown on their own in the flow chart; the rest are "Other cruises". */
    private const FLOW_CRUISES = 8;

    /** @var array<string, float>|null EGP per USD by day (Y-m-d), oldest first; null: amounts stay in USD */
    private ?array $rates = null;

    /** Today's EGP rate, when no guest ever booked in EGP. */
    private ?float $todayRate = null;

    public static function key(): string
    {
        return 'analytics';
    }

    public static function title(): string
    {
        return 'Analytics';
    }

    public static function description(): string
    {
        return 'Sales, money collected and still due, cancellations, customers, agents and staff, payment methods and peak booking times, against the previous period.';
    }

    public static function defaultPreset(): string
    {
        return 'last_30';
    }

    public static function presets(): array
    {
        return array_intersect_key(ReportFilters::PRESETS, array_flip(['last_7', 'last_30', 'month', 'last_month', 'quarter', 'year', 'custom']));
    }

    public static function url(array $query = []): string
    {
        return route('admin.analytics', $query);
    }

    public function view(): string
    {
        return 'admin.analytics.body';
    }

    public function filterView(): ?string
    {
        return 'admin.analytics.currency-filter';
    }

    public function extraQuery(Request $request): array
    {
        return self::currency($request) === 'EGP' ? ['currency' => 'egp'] : [];
    }

    /** The currency the amounts are shown in: "USD" (as stored) or "EGP" (?currency=egp). */
    public static function currency(Request $request): string
    {
        return $request->query('currency') === 'egp' ? 'EGP' : 'USD';
    }

    public function data(ReportFilters $filters, Request $request): array
    {
        $currency = self::currency($request);
        $key = 'analytics:'.md5(json_encode([
            $filters->viewer->id, $filters->query(), $filters->from->toDateTimeString(), $filters->to->toDateTimeString(), $currency,
        ]));
        if ($request->boolean('fresh')) {
            Cache::forget($key);
        }

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->build($filters, $currency));
    }

    /** Everything the page shows, uncached. */
    public function build(ReportFilters $filters, string $currency = 'USD'): array
    {
        $this->rates = $currency === 'EGP' ? self::dailyRates() : null;
        $comparison = $filters->comparison();

        $current = $this->period($filters, $filters->from, $filters->to);
        $previous = $comparison ? $this->period($filters, ...$comparison) : null;
        $asAt = ReceivablesReport::asAt($filters->to);

        return [
            'currency' => $currency,
            'computedAt' => CarbonImmutable::now(),
            'comparison' => $comparison,
            'current' => $current['totals'],
            'previous' => $previous['totals'] ?? null,
            'trend' => $this->trend($filters, $current['sold'], $previous['sold'] ?? null, $comparison),
            'statuses' => [
                'labels' => array_keys(self::STATUSES),
                'current' => $this->statuses($current['sold']),
                'previous' => $previous ? $this->statuses($previous['sold']) : null,
            ],
            'aging' => ['asAt' => $asAt] + $this->aging($filters, $asAt),
            'agents' => $this->ranking($current['sold']->where('confirmed', true)->whereNotNull('agent_id'), 'agent_id', fn () => 'Unknown agent'),
            'staff' => $this->ranking($current['sold']->where('confirmed', true), 'seller_id', fn () => 'Unassigned'),
            'methods' => $this->methods($current['payments'], $previous['payments'] ?? null),
            'heatmap' => $this->heatmap($current['sold']->where('confirmed', true)),
            'flow' => $this->flow($current['sold']),
        ];
    }

    /**
     * One period's bookings sold, payments received and figures.
     *
     * @return array{sold: Collection, payments: Collection, totals: array}
     */
    private function period(ReportFilters $filters, CarbonImmutable $from, CarbonImmutable $to): array
    {
        // Every booking sold in the period (cancelled ones too, for the charts that show them)
        $sold = $filters->sold($from, $to)->toBase()
            ->select(['bookings.id', 'confirmed_at', 'status', 'payment_status', 'grand_total', 'amount_paid', 'agent_id', 'seller_id', 'sailing_id', 'display_currency', 'exchange_rate'])
            ->orderBy('confirmed_at')->get()
            ->map(function ($b) {
                $at = CarbonImmutable::parse($b->confirmed_at);
                $rate = $this->bookingRate($b, $at);
                $total = (float) $b->grand_total;
                $paid = max(0.0, min((float) $b->amount_paid, $total));

                return [
                    'at' => $at,
                    'confirmed' => $b->status === BookingStatus::Confirmed->value,
                    'payment_status' => $b->payment_status,
                    'total' => $total * $rate,
                    'paid' => $paid * $rate,
                    'due' => ($total - $paid) * $rate,
                    'paid_usd' => (float) $b->amount_paid,
                    'agent_id' => $b->agent_id,
                    'seller_id' => $b->seller_id,
                    'sailing_id' => $b->sailing_id,
                ];
            });
        $confirmed = $sold->where('confirmed', true);

        $cancelled = $filters->bookings()->where('status', BookingStatus::Cancelled)->whereBetween('cancelled_at', [$from, $to])->toBase()
            ->select(['grand_total', 'confirmed_at', 'display_currency', 'exchange_rate'])->get()
            ->map(fn ($b) => (float) $b->grand_total * $this->bookingRate($b, CarbonImmutable::parse($b->confirmed_at ?? $from)));

        $payments = (new PaymentsLedgerReport)->entries($filters, $from, $to)->toBase()
            ->select(['type', 'method', 'amount', 'received_at'])->get()
            ->map(fn ($p) => [
                'type' => $p->type,
                'method' => $p->method,
                'amount' => (float) $p->amount * $this->dayRate(CarbonImmutable::parse($p->received_at)),
            ]);
        $in = $payments->where('type', PaymentType::Payment->value);
        $out = $payments->where('type', PaymentType::Refund->value);

        $customers = (new CustomersReport)->buyers($filters, $from, $to)['totals'];

        return [
            'sold' => $sold,
            'payments' => $payments,
            'totals' => [
                'sales' => (float) $confirmed->sum('total'),
                'bookings' => $confirmed->count(),
                'average' => $confirmed->count() ? (float) $confirmed->sum('total') / $confirmed->count() : 0.0,
                'collected' => (float) $in->sum('amount'),
                'payments' => $in->count(),
                'outstanding' => (float) $confirmed->sum('due'),
                'cancelled' => $cancelled->count(),
                'cancelled_value' => (float) $cancelled->sum(),
                'refunded' => (float) $out->sum('amount'),
                'refunds' => $out->count(),
                'customers' => $customers['customers'],
                'new' => $customers['new'],
                'returning' => $customers['returning'],
            ],
        ];
    }

    /**
     * Sold bookings per day / week / month: paid and still to pay (confirmed bookings), cancelled since, and the
     * comparison period's sales lined up bucket by bucket. Every grouping that suits the period's length is sent,
     * the page switches between them.
     */
    private function trend(ReportFilters $filters, Collection $current, ?Collection $previous, ?array $comparison): array
    {
        $days = $filters->days();
        $units = array_values(array_filter(['day', 'week', 'month'], fn ($u) => match ($u) {
            'day' => $days <= 92,
            'week' => $days >= 14 && $days <= 731,
            default => $days >= 60,
        }));
        $default = SalesSummaryReport::granularity($filters);

        $series = [];
        foreach ($units ?: [$default] as $unit) {
            $buckets = self::buckets($filters->from, $filters->to, $unit);
            $empty = array_fill_keys(array_keys($buckets), 0.0);
            [$paid, $unpaid, $cancelled, $count] = [$empty, $empty, $empty, $empty];
            foreach ($current as $b) {
                $k = self::bucketKey($b['at'], $unit);
                if (! isset($buckets[$k])) {
                    continue;
                }
                if ($b['confirmed']) {
                    $paid[$k] += $b['paid'];
                    $unpaid[$k] += $b['due'];
                    $count[$k]++;
                } else {
                    $cancelled[$k] += $b['total'];
                }
            }

            $before = null;
            if ($previous !== null && $comparison) {
                $pb = self::buckets($comparison[0], $comparison[1], $unit);
                $sales = array_fill_keys(array_keys($pb), 0.0);
                foreach ($previous->where('confirmed', true) as $b) {
                    $k = self::bucketKey($b['at'], $unit);
                    if (isset($sales[$k])) {
                        $sales[$k] += $b['total'];
                    }
                }
                $n = count($buckets);
                $before = [
                    'labels' => array_slice(array_pad(array_values($pb), $n, ''), 0, $n),
                    'sales' => array_slice(array_pad(array_map(fn ($v) => round($v, 2), array_values($sales)), $n, null), 0, $n),
                ];
            }

            $round = fn (array $a) => array_map(fn ($v) => round($v, 2), array_values($a));
            $series[$unit] = [
                'labels' => array_values($buckets),
                'paid' => $round($paid),
                'unpaid' => $round($unpaid),
                'cancelled' => $round($cancelled),
                'bookings' => array_map('intval', array_values($count)),
                'previous' => $before,
            ];
        }

        return ['default' => in_array($default, $units, true) ? $default : ($units[0] ?? $default), 'series' => $series];
    }

    /** @return array<string, string> bucket key => label, every day / week / month the period touches */
    public static function buckets(CarbonImmutable $from, CarbonImmutable $to, string $unit): array
    {
        $buckets = [];
        $d = match ($unit) {
            'day' => $from->startOfDay(),
            'week' => $from->startOfWeek(),
            default => $from->startOfMonth(),
        };
        for (; $d <= $to; $d = match ($unit) { 'day' => $d->addDay(), 'week' => $d->addWeek(), default => $d->addMonthNoOverflow() }) {
            $buckets[self::bucketKey($d, $unit)] = $d->format($unit === 'month' ? 'M Y' : 'j M');
        }

        return $buckets;
    }

    private static function bucketKey(CarbonImmutable $d, string $unit): string
    {
        return match ($unit) {
            'day' => $d->format('Y-m-d'),
            'week' => $d->startOfWeek()->format('Y-m-d'),
            default => $d->format('Y-m'),
        };
    }

    /** Confirmed bookings sold in the period by payment status: value and count, in self::STATUSES order. */
    private function statuses(Collection $sold): array
    {
        $out = ['value' => [], 'count' => []];
        foreach (self::STATUSES as $values) {
            $g = $sold->where('confirmed', true)->whereIn('payment_status', array_map(fn ($s) => $s->value, $values));
            $out['value'][] = round((float) $g->sum('total'), 2);
            $out['count'][] = $g->count();
        }

        return $out;
    }

    /** Balances still to pay at $asAt (the Receivables report's), by days since the booking was sold. */
    private function aging(ReportFilters $filters, CarbonImmutable $asAt): array
    {
        $open = (new ReceivablesReport)->open($filters, $asAt);
        $out = ['labels' => array_column(self::AGING, 0), 'value' => [], 'count' => []];
        foreach (self::AGING as [, $min, $max]) {
            $g = $open->filter(fn ($r) => $r['age_days'] >= $min && ($max === null || $r['age_days'] <= $max));
            $out['value'][] = round((float) $g->sum(fn ($r) => $r['due'] * $this->bookingRate($r['booking'], $r['booking']->confirmed_at->toImmutable())), 2);
            $out['count'][] = $g->count();
        }

        return $out;
    }

    /**
     * Confirmed sales per agent or staff member, biggest first: name, total, bookings, average.
     *
     * @return list<array{name: string, total: float, count: int, average: float}>
     */
    private function ranking(Collection $sold, string $column, callable $none): array
    {
        $names = User::whereIn('id', $sold->pluck($column)->filter()->unique()->all())->get(['id', 'name', 'company_name'])
            ->mapWithKeys(fn (User $u) => [$u->id => $u->company_name ?: $u->name]);

        return $sold->groupBy(fn ($b) => (int) $b[$column])->map(fn (Collection $g, int $id) => [
            'name' => $id ? ($names[$id] ?? "#$id") : $none(),
            'total' => round((float) $g->sum('total'), 2),
            'count' => $g->count(),
            'average' => round((float) $g->sum('total') / $g->count(), 2),
        ])->sortByDesc('total')->values()->all();
    }

    /** Money received in each period by payment method (every method, even unused ones). */
    private function methods(Collection $current, ?Collection $previous): array
    {
        $sum = fn (Collection $entries, PaymentMethod $m) => round((float) $entries
            ->where('type', PaymentType::Payment->value)->where('method', $m->value)->sum('amount'), 2);

        return [
            'labels' => array_map(fn (PaymentMethod $m) => $m->label(), PaymentMethod::cases()),
            'current' => array_map(fn (PaymentMethod $m) => $sum($current, $m), PaymentMethod::cases()),
            'previous' => $previous ? array_map(fn (PaymentMethod $m) => $sum($previous, $m), PaymentMethod::cases()) : null,
        ];
    }

    /** Confirmed sales by day of the week (self::WEEK order) and hour of the day, in the app's time zone. */
    private function heatmap(Collection $sold): array
    {
        $rows = array_keys(self::WEEK);
        $total = array_fill(0, 7, array_fill(0, 24, 0.0));
        $count = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($sold as $b) {
            $row = array_search($b['at']->dayOfWeek, $rows, true);
            $total[$row][$b['at']->hour] += $b['total'];
            $count[$row][$b['at']->hour]++;
        }

        return [
            'days' => array_values(self::WEEK),
            'total' => array_map(fn ($r) => array_map(fn ($v) => round($v, 2), $r), $total),
            'count' => $count,
            'timezone' => config('app.timezone'),
        ];
    }

    /**
     * Where the period's sales came from and where they stand: channel → cruise → payment, by value (cancelled
     * bookings included, as their own end). Node keys carry a prefix so a cruise named like a stage stays apart.
     *
     * @return array{flows: list<array{from: string, to: string, flow: float}>, labels: array<string, string>}
     */
    private function flow(Collection $sold): array
    {
        $cruises = Sailing::whereIn('id', $sold->pluck('sailing_id')->unique()->all())
            ->with(['cruise' => fn ($q) => $q->withTrashed()->select(['id', 'name'])])->get(['id', 'cruise_id'])
            ->mapWithKeys(fn (Sailing $s) => [$s->id => $s->cruise?->name ?? 'Unknown cruise']);
        $cruise = fn (array $b) => $cruises[$b['sailing_id']] ?? 'Unknown cruise';
        $top = $sold->groupBy($cruise)->map(fn (Collection $g) => $g->sum('total'))->sortDesc()->keys()->take(self::FLOW_CRUISES)->all();

        $labels = [];
        $flows = [];
        $add = function (string $from, string $to, float $value) use (&$flows) {
            $flows["$from|$to"] = ['from' => $from, 'to' => $to, 'flow' => ($flows["$from|$to"]['flow'] ?? 0) + $value];
        };
        foreach ($sold as $b) {
            if ($b['total'] <= 0) {
                continue;
            }
            $channel = $b['agent_id'] ? 'Agents (B2B)' : 'Website (B2C)';
            $name = in_array($cruise($b), $top, true) ? $cruise($b) : 'Other cruises';
            $stage = match (true) {
                ! $b['confirmed'] => 'Cancelled',
                $b['paid_usd'] <= 0 => 'Unpaid',
                $b['due'] > 0.004 => 'Part paid',
                default => 'Paid in full',
            };
            $labels['ch:'.$channel] = $channel;
            $labels['cr:'.$name] = $name;
            $labels['st:'.$stage] = $stage;
            $add('ch:'.$channel, 'cr:'.$name, $b['total']);
            $add('cr:'.$name, 'st:'.$stage, $b['total']);
        }

        return [
            'flows' => array_values(array_map(fn ($f) => ['flow' => round($f['flow'], 2)] + $f, $flows)),
            'labels' => $labels,
        ];
    }

    /**
     * EGP per USD on each day a guest booked in EGP (the rate their booking kept; the day's average when several),
     * oldest first. The rate for other days: self::dayRate.
     *
     * @return array<string, float>
     */
    public static function dailyRates(): array
    {
        return Booking::query()->where('display_currency', 'EGP')->where('exchange_rate', '>', 1)->whereNotNull('confirmed_at')->toBase()
            ->selectRaw('DATE(confirmed_at) as day, AVG(exchange_rate) as rate')->groupBy('day')->orderBy('day')
            ->pluck('rate', 'day')->map(fn ($r) => (float) $r)->all();
    }

    /**
     * Multiplier for a booking's amounts: 1 in USD; in EGP the rate the booking kept when the guest saw EGP, else
     * the EGP rate of the day it was sold.
     */
    private function bookingRate(object $booking, CarbonImmutable $soldAt): float
    {
        if ($this->rates === null) {
            return 1.0;
        }
        $own = (float) $booking->exchange_rate;

        return $booking->display_currency === 'EGP' && $own > 1 ? $own : $this->dayRate($soldAt);
    }

    /**
     * Multiplier for an amount of a given day: 1 in USD; in EGP the rate of that day, else of the last day before it
     * with one, else of the first day after it, else today's rate.
     */
    private function dayRate(CarbonImmutable $at): float
    {
        if ($this->rates === null) {
            return 1.0;
        }
        if (! $this->rates) {
            return $this->todayRate ??= app(CurrencyService::class)->rate('EGP');
        }
        $day = $at->toDateString();
        if (isset($this->rates[$day])) {
            return $this->rates[$day];
        }
        $before = null;
        foreach ($this->rates as $d => $rate) {
            if ($d > $day) {
                return $before ?? $rate;
            }
            $before = $rate;
        }

        return $before;
    }

    /** Amount with its currency: "$1,250" or "EGP 62,500". */
    public static function money(float|int|null $amount, string $currency): string
    {
        return $currency === 'EGP'
            ? ($amount < 0 ? '−' : '').'EGP '.number_format(abs((float) $amount))
            : \App\Support\Format::money($amount);
    }

    public function workbook(ReportFilters $filters): Xlsx
    {
        $d = $this->build($filters, self::currency(request()));
        $c = $d['current'];
        $p = $d['previous'];
        $money = $d['currency'] === 'EGP' ? 'number' : 'money';

        $xlsx = (new Xlsx)->sheet('Analytics', [34, 18, 18, 14, 14]);
        $this->heading($xlsx, $filters);
        if ($d['currency'] === 'EGP') {
            $xlsx->row([['Amounts in EGP, each at the rate of its own day', 'subtitle']])->row();
        }

        self::keyFigures($xlsx, $c, $p, [
            ['Net sales', 'sales', $money],
            ['Bookings sold', 'bookings', 'int'],
            ['Average booking', 'average', $money],
            ['Collected (payments received)', 'collected', $money],
            ['Still to collect on bookings sold', 'outstanding', $money],
            ['Bookings cancelled', 'cancelled', 'int'],
            ['Value of bookings cancelled', 'cancelled_value', $money],
            ['Refunded', 'refunded', $money],
            ['Customers', 'customers', 'int'],
            ['   New', 'new', 'int'],
            ['   Returning', 'returning', 'int'],
        ]);

        $s = $d['statuses'];
        self::table($xlsx, 'Payment status (bookings sold)', ['Status', 'Bookings', 'Value', $p ? 'Before: bookings' : '', $p ? 'Before: value' : ''],
            collect($s['labels'])->map(fn ($label, $i) => [$label, [$s['current']['count'][$i], 'int'], [$s['current']['value'][$i], $money],
                $s['previous'] ? [$s['previous']['count'][$i], 'int'] : null, $s['previous'] ? [$s['previous']['value'][$i], $money] : null]));

        $a = $d['aging'];
        self::table($xlsx, 'Still to pay on '.$a['asAt']->format('j M Y').', by days since sold', ['Age', 'Bookings', 'Still to pay'],
            collect($a['labels'])->map(fn ($label, $i) => [$label, [$a['count'][$i], 'int'], [$a['value'][$i], $money]]));

        $rank = fn (array $rows) => collect($rows)->map(fn ($r) => [$r['name'], [$r['count'], 'int'], [$r['total'], $money], [$r['average'], $money]]);
        self::table($xlsx, 'Sales by agent', ['Agent', 'Bookings', 'Sales', 'Average'], $rank($d['agents']));
        self::table($xlsx, 'Sales by staff member (assigned to)', ['Staff member', 'Bookings', 'Sales', 'Average'], $rank($d['staff']));

        $m = $d['methods'];
        self::table($xlsx, 'Money received by payment method', ['Method', 'This period', $m['previous'] ? 'Comparison' : ''],
            collect($m['labels'])->map(fn ($label, $i) => [$label, [$m['current'][$i], $money], $m['previous'] ? [$m['previous'][$i], $money] : null]));

        $t = $d['trend']['series'][$d['trend']['default']];
        self::table($xlsx, 'Sales by '.$d['trend']['default'], ['Period', 'Paid', 'Still to pay', 'Cancelled', 'Bookings'],
            collect($t['labels'])->map(fn ($label, $i) => [$label, [$t['paid'][$i], $money], [$t['unpaid'][$i], $money], [$t['cancelled'][$i], $money], [$t['bookings'][$i], 'int']]));

        return $xlsx;
    }

    protected function heading(Xlsx $xlsx, ReportFilters $filters): Xlsx
    {
        $comparison = $filters->comparison();

        return $xlsx->row([[static::title(), 'title']], 30)
            ->row([['Safer Cruise · '.$filters->periodLabel()
                .($comparison ? ' · compared with '.ReportFilters::label(...$comparison) : '').' · amounts in '.self::currency(request()), 'subtitle']])
            ->row([['Filters: '.(implode(' · ', $filters->describe()) ?: 'none'), 'subtitle']])
            ->row([['Exported '.now()->format('j M Y, H:i').' by '.$filters->viewer->name, 'subtitle']])
            ->row();
    }
}
