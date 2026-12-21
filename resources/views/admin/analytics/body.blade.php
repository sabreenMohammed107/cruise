@use('App\Reports\AnalyticsReport')
@use('App\Reports\SalesSummaryReport')
{{-- Admin → Analytics, the figures and charts (App\Reports\AnalyticsReport::build). Inside admin.analytics.show.
     Charts: Chart.js 4 (as the reports) and its sankey plugin; the heatmap is an HTML table. The switches above a
     chart (daily / weekly, value / count, …) redraw it from the data already on the page and fire "report:changed",
     so the Print / PDF sheets follow what the screen shows. Nothing here may depend on lg: / xl: for print
     ([data-print-cols] sets a grid's columns on paper). --}}
@php
  $c = $current;
  $p = $previous;
  $money = fn ($v) => AnalyticsReport::money($v, $currency);
  $chg = fn (string $k) => $p ? SalesSummaryReport::change($c[$k], $p[$k]) : null;
  $was = fn (string $k, bool $isMoney = true) => $p ? ($isMoney ? $money($p[$k]) : number_format($p[$k])) : null;
  $units = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'];
  $toggle = function (string $chart, array $choices, string $current, string $label) {
      $html = '<div class="an-seg no-print" data-toggle="'.e($chart).'" role="group" aria-label="'.e($label).'">';
      foreach ($choices as $value => $text) {
          $html .= '<button type="button" data-value="'.e($value).'" aria-pressed="'.($value === $current ? 'true' : 'false').'">'.e($text).'</button>';
      }

      return new \Illuminate\Support\HtmlString($html.'</div>');
  };
  $metrics = ['total' => 'Total', 'count' => 'Bookings', 'average' => 'Average'];
  $zone = str_replace('_', ' ', last(explode('/', $heatmap['timezone'])));
  $chartData = compact('currency', 'trend', 'statuses', 'aging', 'agents', 'staff', 'methods', 'heatmap', 'flow');
@endphp

<style>
  .an-seg { display: inline-flex; border: 1px solid #D5E1EC; border-radius: 9999px; overflow: hidden; background: #fff; }
  .an-seg button { padding: .3rem .85rem; font-size: .8125rem; font-weight: 600; color: #5B6B7F; }
  .an-seg button + button { border-inline-start: 1px solid #D5E1EC; }
  .an-seg button[aria-pressed="true"] { background: #1B72BF; color: #fff; }
  .an-seg button:focus-visible { outline: 2px solid #1B72BF; outline-offset: -2px; }
  .an-legend { display: flex; flex-wrap: wrap; gap: .35rem 1rem; font-size: .8125rem; color: #5B6B7F; }
  .an-legend i { display: inline-block; width: .7rem; height: .7rem; border-radius: 3px; margin-inline-end: .35rem; vertical-align: -1px; }
  .an-legend i.dash { height: 0; border-top: 2px dashed #3E4C5E; border-radius: 0; vertical-align: 3px; }
  .an-heat { display: grid; grid-template-columns: 2.6rem repeat(24, minmax(0, 1fr)); gap: 2px; min-width: 640px; }
  .an-heat-h, .an-heat-d { font-size: .6875rem; font-weight: 600; color: #5B6B7F; }
  .an-heat-d { align-self: center; }
  .an-heat-c { height: 1.75rem; border-radius: 3px; background: #F1F5F9; }
</style>

{{-- Headline figures --}}
<div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mt-6" data-print-cols style="--cols: 4">
  @include('admin.reports.partials.kpi', ['icon' => 'chart', 'label' => 'Net sales', 'value' => $money($c['sales']), 'change' => $chg('sales'), 'previous' => $was('sales'),
    'hint' => number_format($c['bookings']).' '.Str::plural('booking', $c['bookings']).($c['bookings'] ? ' · average '.$money($c['average']) : '')])
  @include('admin.reports.partials.kpi', ['icon' => 'card', 'label' => 'Collected', 'value' => $money($c['collected']), 'change' => $chg('collected'), 'previous' => $was('collected'),
    'hint' => number_format($c['payments']).' '.Str::plural('payment', $c['payments']).' received'])
  @include('admin.reports.partials.kpi', ['icon' => 'clock', 'label' => 'Still to collect', 'value' => $money($c['outstanding']), 'change' => $chg('outstanding'), 'previous' => $was('outstanding'), 'invert' => true,
    'hint' => 'On the bookings sold in this period'])
  @include('admin.reports.partials.kpi', ['icon' => 'alert', 'label' => 'Refunded', 'value' => $money($c['refunded']), 'change' => $chg('refunded'), 'previous' => $was('refunded'), 'invert' => true,
    'hint' => number_format($c['refunds']).' '.Str::plural('refund', $c['refunds'])])
  @include('admin.reports.partials.kpi', ['icon' => 'ticket', 'label' => 'Cancelled', 'value' => $money($c['cancelled_value']), 'change' => $chg('cancelled_value'), 'previous' => $was('cancelled_value'), 'invert' => true,
    'hint' => number_format($c['cancelled']).' '.Str::plural('booking', $c['cancelled']).' cancelled in this period'])
  @include('admin.reports.partials.kpi', ['icon' => 'users', 'label' => 'Customers', 'value' => number_format($c['customers']), 'change' => $chg('customers'), 'previous' => $was('customers', false),
    'hint' => 'Each counted once'])
  @include('admin.reports.partials.kpi', ['icon' => 'user', 'label' => 'New customers', 'value' => number_format($c['new']), 'change' => $chg('new'), 'previous' => $was('new', false),
    'hint' => 'First booking ever in this period'])
  @include('admin.reports.partials.kpi', ['icon' => 'heart', 'label' => 'Returning customers', 'value' => number_format($c['returning']), 'change' => $chg('returning'), 'previous' => $was('returning', false),
    'hint' => 'Had booked with us before'])
</div>

{{-- Sales over time --}}
<section class="card p-5 mt-6">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <h2 class="font-display font-semibold text-lg">Paid, still to pay and cancelled</h2>
      <p class="text-sm text-muted">Bookings sold in this period, by the day they were sold</p>
    </div>
    {{ $toggle('trend', array_intersect_key($units, $trend['series']), $trend['default'], 'Group by') }}
  </div>
  <div class="an-legend mt-3">
    <span><i style="background:#1B72BF"></i>Paid</span>
    <span><i style="background:#F7941D"></i>Still to pay</span>
    <span><i style="background:#A3B0BF"></i>Cancelled</span>
    @if ($p)<span><i class="dash"></i>Comparison period: net sales</span>@endif
  </div>
  <div class="relative h-72 mt-3"><canvas id="an-trend" role="img" aria-label="Paid, still to pay and cancelled over time"></canvas></div>
</section>

<div class="grid lg:grid-cols-2 gap-6 mt-6 items-start" data-print-group>
  <section class="card p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="font-display font-semibold text-lg">Payment status</h2>
        <p class="text-sm text-muted">Confirmed bookings sold in the period</p>
      </div>
      {{ $toggle('statuses', ['value' => 'Value', 'count' => 'Bookings'], 'value', 'Show') }}
    </div>
    <div class="an-legend mt-3">
      <span><i style="background:#1B72BF"></i>This period</span>
      @if ($p)<span><i style="background:#9CC3E6"></i>Comparison period</span>@endif
    </div>
    <div class="relative h-64 mt-3"><canvas id="an-statuses" role="img" aria-label="Bookings by payment status"></canvas></div>
  </section>

  <section class="card p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="font-display font-semibold text-lg">Unpaid balances by age</h2>
        <p class="text-sm text-muted">Still to pay on {{ $aging['asAt']->format('j M Y') }}, by days since the booking was sold</p>
      </div>
      {{ $toggle('aging', ['value' => 'Value', 'count' => 'Bookings'], 'value', 'Show') }}
    </div>
    <div class="relative h-64 mt-3"><canvas id="an-aging" role="img" aria-label="Unpaid balances by age"></canvas></div>
  </section>
</div>

<div class="grid lg:grid-cols-2 gap-6 mt-6 items-start" data-print-group>
  @foreach (['agents' => ['Sales by agent', 'Agent bookings (B2B), confirmed', 'No agent bookings in this period.'],
             'staff' => ['Sales by staff member', 'Confirmed bookings by the staff member they are assigned to', 'No bookings in this period.']] as $key => [$title, $sub, $none])
    <section class="card p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 class="font-display font-semibold text-lg">{{ $title }}</h2>
          <p class="text-sm text-muted">{{ $sub }}@if (count($$key) > 10) · top 10 @endif</p>
        </div>
        @if (count($$key)){{ $toggle($key, $metrics, 'total', 'Show') }}@endif
      </div>
      @if (count($$key))
        <div class="relative mt-3" style="height: {{ 40 + min(10, count($$key)) * 34 }}px"><canvas id="an-{{ $key }}" role="img" aria-label="{{ $title }}"></canvas></div>
      @else
        <p class="text-muted text-sm mt-4">{{ $none }}</p>
      @endif
    </section>
  @endforeach
</div>

{{-- Payment methods --}}
<section class="card p-5 mt-6">
  <h2 class="font-display font-semibold text-lg">Payment methods</h2>
  <p class="text-sm text-muted">Money received in the period, by how it was paid</p>
  <div class="an-legend mt-3">
    <span><i style="background:#1B72BF"></i>This period</span>
    @if ($p)<span><i style="background:#9CC3E6"></i>Comparison period</span>@endif
  </div>
  @php
    $usedMethods = collect($methods['labels'])->keys()->filter(fn ($i) => $methods['current'][$i] > 0 || ($methods['previous'][$i] ?? 0) > 0)->count();
  @endphp
  <div class="relative mt-3" style="height: {{ 40 + max(1, $usedMethods) * ($p ? 46 : 34) }}px"><canvas id="an-methods" role="img" aria-label="Money received by payment method"></canvas></div>
</section>

{{-- Peak times --}}
<section class="card p-5 mt-6">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <h2 class="font-display font-semibold text-lg">When bookings come in</h2>
      <p class="text-sm text-muted">Confirmed bookings sold in the period, by day of the week and hour ({{ $zone }} time). Darker: more.</p>
    </div>
    {{ $toggle('heatmap', $metrics, 'count', 'Show') }}
  </div>
  {{-- A grid, not a table: a printed sheet keeps it whole (the print script splits tables row by row) --}}
  <div class="overflow-x-auto mt-4">
    <div class="an-heat" id="an-heatmap" role="img" aria-label="Bookings by day of the week and hour">
      <span></span>@for ($h = 0; $h < 24; $h++)<span class="an-heat-h">{{ $h % 3 === 0 ? sprintf('%02d', $h) : '' }}</span>@endfor
      @foreach ($heatmap['days'] as $day)
        <span class="an-heat-d">{{ $day }}</span>@for ($h = 0; $h < 24; $h++)<span class="an-heat-c" data-day="{{ $loop->index }}" data-hour="{{ $h }}"></span>@endfor
      @endforeach
    </div>
  </div>
  <p class="text-xs text-muted mt-2">Bookings entered by the team count at the time they were entered.</p>
</section>

{{-- Channel → cruise → payment --}}
<section class="card p-5 mt-6">
  <h2 class="font-display font-semibold text-lg">From channel to payment</h2>
  <p class="text-sm text-muted">The value of the bookings sold in the period: where they came from, which cruise, and where their payment stands</p>
  @if (count($flow['flows']))
    <div class="relative h-96 mt-4"><canvas id="an-flow" role="img" aria-label="Sales by channel, cruise and payment"></canvas></div>
  @else
    <p class="text-muted text-sm mt-4">No bookings sold in this period.</p>
  @endif
</section>

@push('scripts')
  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chartjs-chart-sankey@0.12.1/dist/chartjs-chart-sankey.min.js"></script>
  <script>
    (() => {
      if (!window.Chart) return;
      const D = @json($chartData);
      const C = { blue: '#1B72BF', light: '#9CC3E6', orange: '#F7941D', gray: '#A3B0BF', line: '#3E4C5E', grid: '#E2EAF2', ink: '#5B6B7F' };
      const sym = D.currency === 'EGP' ? 'EGP ' : '$';
      const money = (v) => (v < 0 ? '−' : '') + sym + Math.round(Math.abs(v ?? 0)).toLocaleString('en-US');
      const compact = (v) => sym + new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(v);
      const num = (v) => Math.round(v ?? 0).toLocaleString('en-US');
      const fmt = (metric) => (metric === 'count' ? num : money);
      const axis = (metric) => (metric === 'count' ? (v) => (Number.isInteger(v) ? num(v) : '') : compact);
      Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
      Chart.defaults.color = C.ink;
      const base = { maintainAspectRatio: false, animation: false, plugins: { legend: { display: false } } };
      const grid = { color: C.grid };
      const charts = {};
      const make = (key, config) => {
        const el = document.getElementById('an-' + key);
        if (!el) return;
        charts[key]?.destroy();
        charts[key] = new Chart(el, config);
      };
      const cut = (s) => (s.length > 26 ? s.slice(0, 25) + '…' : s);

      const draw = {
        trend(unit) {
          const t = D.trend.series[unit];
          const bar = (label, data, color) => ({ type: 'bar', label, data, backgroundColor: color, borderColor: '#fff', borderWidth: { top: 2 }, borderRadius: 3, maxBarThickness: 44, stack: 's', order: 2 });
          const datasets = [bar('Paid', t.paid, C.blue), bar('Still to pay', t.unpaid, C.orange), bar('Cancelled', t.cancelled, C.gray)];
          if (t.previous) datasets.push({ type: 'line', label: 'Comparison', data: t.previous.sales, borderColor: C.line, borderDash: [6, 4], borderWidth: 2, pointRadius: 0, pointHoverRadius: 4, tension: 0.25, spanGaps: true, order: 1 });
          make('trend', {
            data: { labels: t.labels, datasets },
            options: { ...base, interaction: { mode: 'index', intersect: false },
              plugins: { legend: { display: false }, tooltip: { callbacks: {
                title: (items) => (items.length ? (unit === 'week' ? 'Week of ' : '') + t.labels[items[0].dataIndex] + ' · ' + t.bookings[items[0].dataIndex] + ' bookings' : ''),
                label: (ctx) => ctx.dataset.type === 'line' ? `Comparison (${t.previous.labels[ctx.dataIndex] || '—'}): ${money(ctx.raw)}` : `${ctx.dataset.label}: ${money(ctx.raw)}`,
              } } },
              scales: { x: { stacked: true, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true } }, y: { stacked: true, beginAtZero: true, grid, ticks: { callback: compact } } } },
          });
        },
        statuses(metric) {
          const s = D.statuses;
          const datasets = [{ label: 'This period', data: s.current[metric], backgroundColor: C.blue, borderRadius: 4, maxBarThickness: 36 }];
          if (s.previous) datasets.push({ label: 'Comparison period', data: s.previous[metric], backgroundColor: C.light, borderRadius: 4, maxBarThickness: 36 });
          make('statuses', { type: 'bar', data: { labels: s.labels, datasets },
            options: { ...base, interaction: { mode: 'index', intersect: false },
              plugins: { legend: { display: false }, tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${fmt(metric)(ctx.raw)}` } } },
              scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid, ticks: { callback: axis(metric) } } } } });
        },
        aging(metric) {
          const a = D.aging;
          make('aging', { type: 'bar', data: { labels: a.labels, datasets: [{ label: metric === 'count' ? 'Bookings' : 'Still to pay', data: a[metric], backgroundColor: C.orange, borderRadius: 4, maxBarThickness: 48 }] },
            options: { ...base, plugins: { legend: { display: false }, tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${fmt(metric)(ctx.raw)}` } } },
              scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid, ticks: { callback: axis(metric) } } } } });
        },
        ranking(key, metric) {
          const rows = [...D[key]].sort((a, b) => b[metric] - a[metric]).slice(0, 10);
          const label = { total: 'Sales', count: 'Bookings', average: 'Average booking' }[metric];
          make(key, { type: 'bar', data: { labels: rows.map((r) => cut(r.name)), datasets: [{ label, data: rows.map((r) => r[metric]), backgroundColor: C.blue, borderRadius: 4, maxBarThickness: 22 }] },
            options: { ...base, indexAxis: 'y',
              plugins: { legend: { display: false }, tooltip: { callbacks: {
                title: (items) => rows[items[0].dataIndex].name,
                label: (ctx) => { const r = rows[ctx.dataIndex]; return [`Sales: ${money(r.total)}`, `Bookings: ${num(r.count)}`, `Average: ${money(r.average)}`]; },
              } } },
              scales: { x: { beginAtZero: true, grid, ticks: { callback: axis(metric), maxRotation: 0, autoSkip: true } }, y: { grid: { display: false } } } } });
        },
        agents(metric) { this.ranking('agents', metric); },
        staff(metric) { this.ranking('staff', metric); },
        methods() {
          const m = D.methods;
          let idx = m.labels.map((_, i) => i).filter((i) => m.current[i] > 0 || (m.previous?.[i] ?? 0) > 0);
          if (!idx.length) idx = m.labels.map((_, i) => i).slice(0, 3);
          const pick = (arr) => idx.map((i) => arr[i]);
          const datasets = [{ label: 'This period', data: pick(m.current), backgroundColor: C.blue, borderRadius: 4, maxBarThickness: 18 }];
          if (m.previous) datasets.push({ label: 'Comparison period', data: pick(m.previous), backgroundColor: C.light, borderRadius: 4, maxBarThickness: 18 });
          make('methods', { type: 'bar', data: { labels: pick(m.labels), datasets },
            options: { ...base, indexAxis: 'y', interaction: { mode: 'index', intersect: false },
              plugins: { legend: { display: false }, tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${money(ctx.raw)}` } } },
              scales: { x: { beginAtZero: true, grid, ticks: { callback: compact, maxRotation: 0, autoSkip: true } }, y: { grid: { display: false } } } } });
        },
        heatmap(metric) {
          const h = D.heatmap;
          const value = (d, hr) => metric === 'count' ? h.count[d][hr] : metric === 'total' ? h.total[d][hr] : (h.count[d][hr] ? h.total[d][hr] / h.count[d][hr] : 0);
          let max = 0;
          h.days.forEach((_, d) => { for (let hr = 0; hr < 24; hr++) max = Math.max(max, value(d, hr)); });
          document.querySelectorAll('#an-heatmap .an-heat-c').forEach((cell) => {
            const d = +cell.dataset.day;
            const hr = +cell.dataset.hour;
            const v = value(d, hr);
            const n = h.count[d][hr];
            cell.style.background = v > 0 ? `rgba(27, 114, 191, ${(0.12 + 0.88 * v / max).toFixed(3)})` : '';
            const hh = String(hr).padStart(2, '0');
            cell.title = `${h.days[d]} ${hh}:00–${hh}:59 · ${num(n)} ${n === 1 ? 'booking' : 'bookings'}` + (n ? ` · ${money(h.total[d][hr])}` + (metric === 'average' ? ` · average ${money(v)}` : '') : '');
          });
        },
        flow() {
          const f = D.flow;
          if (!f.flows.length || !Chart.registry.controllers.get('sankey')) return;
          const stage = { 'st:Paid in full': '#12805C', 'st:Part paid': '#D9822B', 'st:Unpaid': '#B42318', 'st:Cancelled': '#8C99A8' };
          const color = (key) => key === 'ch:Website (B2C)' ? C.blue : key === 'ch:Agents (B2B)' ? C.orange : stage[key] ?? '#6E9CC9';
          make('flow', { type: 'sankey', data: { datasets: [{
            data: f.flows, labels: f.labels, colorFrom: (c) => color(c.dataset.data[c.dataIndex].from), colorTo: (c) => color(c.dataset.data[c.dataIndex].to),
            colorMode: 'gradient', alpha: 0.45, borderWidth: 0, nodeWidth: 12, size: 'max', font: { size: 12, weight: '600' }, color: '#1C2B3A',
          }] }, options: { ...base, plugins: { legend: { display: false }, tooltip: { callbacks: {
            title: () => '', label: (ctx) => `${f.labels[ctx.raw.from]} → ${f.labels[ctx.raw.to]}: ${money(ctx.raw.flow)}`,
          } } } } });
        },
      };

      draw.trend(D.trend.default);
      draw.statuses('value');
      draw.aging('value');
      if (D.agents.length) draw.agents('total');
      if (D.staff.length) draw.staff('total');
      draw.methods();
      draw.heatmap('count');
      draw.flow();

      document.querySelectorAll('[data-toggle]').forEach((group) => group.addEventListener('click', (e) => {
        const b = e.target.closest('button[data-value]');
        if (!b || b.getAttribute('aria-pressed') === 'true') return;
        group.querySelectorAll('button').forEach((x) => x.setAttribute('aria-pressed', x === b ? 'true' : 'false'));
        draw[group.dataset.toggle](b.dataset.value);
        document.dispatchEvent(new Event('report:changed'));
      }));
    })();
  </script>
@endpush
