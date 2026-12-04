<?php

namespace App\Reports;

use App\Enums\BookingStatus;
use App\Models\User;
use App\Support\Xlsx;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Agents report (step 44): every current agent (users with the role "agent") with what they booked in the period.
 * Bookings are counted by the date they were made (confirmed_at, as the other reports), all time by default.
 * Bookings: all of them, with how many are confirmed and cancelled. Revenue (net, what the agent pays: grand_total)
 * and commission (agent_discount_total) leave cancelled bookings out, as Admin → Agents does.
 *
 * Own filters (filterView): activity (with / without bookings in the period) and a search on name, company, email
 * and phone. The figures at the top cover every agent; the table and the Excel file the filtered ones.
 * Admins only (gate manage-users), like the Agents section: it lists the agents' emails and phones.
 * Words: lang/{en,ar}/admin_reports.php (the panel is shown in English).
 */
class AgentsReport extends Report
{
    public const ACTIVITY = ['all', 'with', 'without'];

    public const PER_PAGE = 25;

    public static function key(): string
    {
        return 'agents';
    }

    public static function title(): string
    {
        return __('admin_reports.agents.title');
    }

    public static function description(): string
    {
        return __('admin_reports.agents.description');
    }

    public static function icon(): string
    {
        return 'award';
    }

    public static function ability(): ?string
    {
        return 'manage-users';
    }

    public static function defaultPreset(): string
    {
        return ReportFilters::ALL_TIME;
    }

    public static function presets(): array
    {
        return [ReportFilters::ALL_TIME => __('admin_reports.agents.all_time')] + ReportFilters::PRESETS;
    }

    public static function compares(): bool
    {
        return false;
    }

    /** No channel, cruise, sailing, seller or agent filter: activity and search instead (filterView). */
    public static function filters(): array
    {
        return [];
    }

    public function view(): string
    {
        return 'admin.reports.agents';
    }

    public function filterView(): ?string
    {
        return 'admin.reports.partials.agents-filters';
    }

    public function extraQuery(Request $request): array
    {
        $o = $this->options($request);

        return array_filter(['activity' => $o['activity'] !== 'all' ? $o['activity'] : null, 'q' => $o['q']]);
    }

    /** @return array{activity: string, q: ?string} */
    public function options(Request $request): array
    {
        $v = $request->validate([
            'activity' => ['nullable', Rule::in(self::ACTIVITY)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $q = trim((string) ($v['q'] ?? ''));

        return ['activity' => $v['activity'] ?? 'all', 'q' => $q !== '' ? $q : null];
    }

    public function data(ReportFilters $filters, Request $request): array
    {
        $o = $this->options($request);
        $all = $this->agents($filters);
        $rows = self::filter($all, $o['activity'], $o['q']);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return [
            'kpis' => self::kpis($all),
            'agents' => (new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, [
                'path' => $request->url(),
                'query' => $filters->query() + $this->extraQuery($request),
            ])),
            'totals' => self::totals($rows),
            'activity' => $o['activity'],
            'q' => $o['q'],
        ];
    }

    /**
     * Every agent the viewer may see, with their bookings in the period; most revenue first, then most bookings,
     * then by company and name.
     *
     * @return Collection<int, array>
     */
    public function agents(ReportFilters $filters): Collection
    {
        $cancelled = BookingStatus::Cancelled->value;
        $byAgent = $filters->bookings()->whereNotNull('agent_id')
            ->when($filters->preset !== ReportFilters::ALL_TIME, fn ($q) => $q->whereBetween('confirmed_at', [$filters->from, $filters->to]))
            ->toBase()
            ->selectRaw('agent_id, COUNT(*) as bookings,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as confirmed,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN status != ? THEN grand_total ELSE 0 END) as revenue,
                SUM(CASE WHEN status != ? THEN agent_discount_total ELSE 0 END) as commission,
                MAX(confirmed_at) as last_booking', [BookingStatus::Confirmed->value, $cancelled, $cancelled, $cancelled])
            ->groupBy('agent_id')->get()->keyBy('agent_id');

        return User::query()->agents()->visibleTo($filters->viewer)->with('agentTier:id,name')
            ->get(['id', 'name', 'company_name', 'email', 'phone_dial', 'phone', 'agent_tier_id', 'created_at'])
            ->map(function (User $u) use ($byAgent) {
                $b = $byAgent[$u->id] ?? null;

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'company' => $u->company_name,
                    'tier' => $u->agentTier?->name,
                    'email' => $u->email,
                    'phone' => $u->phone ? $u->full_phone : null,
                    'bookings' => (int) ($b->bookings ?? 0),
                    'confirmed' => (int) ($b->confirmed ?? 0),
                    'cancelled' => (int) ($b->cancelled ?? 0),
                    'revenue' => round((float) ($b->revenue ?? 0), 2),
                    'commission' => round((float) ($b->commission ?? 0), 2),
                    'last_booking' => $b?->last_booking ? CarbonImmutable::parse($b->last_booking) : null,
                    'joined' => $u->created_at?->toImmutable(),
                ];
            })
            ->sortBy([['revenue', 'desc'], ['bookings', 'desc'], [fn ($a, $b) => strcasecmp($a['company'] ?: $a['name'], $b['company'] ?: $b['name'])]])
            ->values();
    }

    /** The table's rows: activity (with / without bookings in the period) and the search (name, company, email, phone). */
    public static function filter(Collection $agents, string $activity, ?string $q): Collection
    {
        $digits = $q ? preg_replace('/\D+/', '', $q) : '';

        return $agents
            ->when($activity === 'with', fn ($c) => $c->where('bookings', '>', 0))
            ->when($activity === 'without', fn ($c) => $c->where('bookings', 0))
            ->when($q, fn ($c) => $c->filter(fn ($a) => collect([$a['name'], $a['company'], $a['email'], $a['phone']])
                ->contains(fn ($v) => $v && mb_stripos($v, $q) !== false)
                // A phone typed with other spaces or dashes
                || (strlen($digits) >= 4 && $a['phone'] && str_contains(preg_replace('/\D+/', '', $a['phone']), $digits))))
            ->values();
    }

    /** The cards: agents, with / without bookings, and what they sold (whatever the activity and search). */
    public static function kpis(Collection $agents): array
    {
        $with = $agents->where('bookings', '>', 0)->count();

        return ['agents' => $agents->count(), 'with' => $with, 'without' => $agents->count() - $with] + self::totals($agents);
    }

    public static function totals(Collection $rows): array
    {
        return [
            'rows' => $rows->count(),
            'bookings' => (int) $rows->sum('bookings'),
            'confirmed' => (int) $rows->sum('confirmed'),
            'cancelled' => (int) $rows->sum('cancelled'),
            'revenue' => (float) $rows->sum('revenue'),
            'commission' => (float) $rows->sum('commission'),
        ];
    }

    /** Sheets: Summary (the cards) and Agents (every filtered agent, no pages, with a totals row). */
    public function workbook(ReportFilters $filters): Xlsx
    {
        $o = $this->options(request());
        $all = $this->agents($filters);
        $rows = self::filter($all, $o['activity'], $o['q']);
        $k = self::kpis($all);
        $t = fn (string $key) => __("admin_reports.agents.$key");

        $xlsx = (new Xlsx)->sheet($t('sheet_summary'), [44, 18]);
        $this->heading($xlsx, $filters);
        if ($o['activity'] !== 'all' || $o['q']) {
            $xlsx->row([[$t('table_filters').': '.implode(' · ', array_filter([
                $o['activity'] !== 'all' ? $t('activity_'.$o['activity']) : null,
                $o['q'] ? $t('search').': "'.$o['q'].'"' : null,
            ])), 'subtitle']])->row();
        }
        self::table($xlsx, $t('key_figures'), ['', ''], [
            [$t('kpi_agents'), [$k['agents'], 'int']],
            [$t('kpi_with'), [$k['with'], 'int']],
            [$t('kpi_without'), [$k['without'], 'int']],
            [$t('kpi_bookings'), [$k['bookings'], 'int']],
            ['   '.$t('confirmed'), [$k['confirmed'], 'int']],
            ['   '.$t('cancelled'), [$k['cancelled'], 'int']],
            [$t('kpi_revenue'), [$k['revenue'], 'money']],
            [$t('kpi_commission'), [$k['commission'], 'money']],
        ]);

        $xlsx->sheet($t('sheet_agents'), [26, 28, 14, 30, 18, 12, 10, 11, 11, 15, 14, 14, 13], table: true)
            ->row([$t('col_agent'), $t('col_agency'), $t('col_type'), $t('col_email'), $t('col_phone'), $t('col_activity'),
                $t('col_bookings'), $t('confirmed'), $t('cancelled'), $t('col_revenue'), $t('col_commission'), $t('col_last_booking'), $t('col_joined')], 32);
        foreach ($rows as $r) {
            $xlsx->row([$r['name'], $r['company'], $r['tier'], $r['email'], $r['phone'], $r['bookings'] ? $t('active') : $t('inactive'),
                [$r['bookings'], 'int'], [$r['confirmed'], 'int'], [$r['cancelled'], 'int'], [$r['revenue'], 'money'], [$r['commission'], 'money'],
                $r['last_booking'] ? [$r['last_booking'], 'date'] : ['—', 'muted'], $r['joined'] ? [$r['joined'], 'date'] : ['—', 'muted']]);
        }
        $sum = self::totals($rows);
        $xlsx->row([[trans_choice('admin_reports.agents.total_agents', $sum['rows'], ['count' => number_format($sum['rows'])]), 'total'], ['', 'total'], ['', 'total'], ['', 'total'], ['', 'total'], ['', 'total'],
            [$sum['bookings'], 'total_int'], [$sum['confirmed'], 'total_int'], [$sum['cancelled'], 'total_int'],
            [$sum['revenue'], 'total_money'], [$sum['commission'], 'total_money'], ['', 'total'], ['', 'total']], 22);

        return $xlsx;
    }
}
