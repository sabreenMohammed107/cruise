{{-- Sales month by month (AgentStatement::monthly()): stacked bars, paid / still to pay / cancelled, with a hover
     tooltip, a legend, and the same figures as a table (the orange and gray bars are under 3:1 against white, so the
     numbers are always there to read). Chart.js 4, as Admin → Analytics, and the same colours.
     $id (unique on the page), $series, optional $height (Tailwind class). --}}
@use('App\Support\Format')
@php
  $colors = ['paid' => '#1B72BF', 'due' => '#F7941D', 'cancelled' => '#A3B0BF'];
  $names = ['paid' => __('agent.chart.paid'), 'due' => __('agent.chart.due'), 'cancelled' => __('agent.chart.cancelled')];
  $empty = array_sum($series['bookings']) === 0;
@endphp
<div data-month-chart="{{ $id }}">
  <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs font-semibold text-muted" aria-hidden="true">
    @foreach ($colors as $key => $color)
      <span class="inline-flex items-center gap-1.5"><i class="inline-block w-2.5 h-2.5 rounded-sm" style="background: {{ $color }}"></i>{{ $names[$key] }}</span>
    @endforeach
  </div>
  <div class="relative {{ $height ?? 'h-64' }} mt-3">
    <canvas id="chart-{{ $id }}" role="img" aria-label="{{ __('agent.chart.label') }}"></canvas>
    @if ($empty)
      <p class="absolute inset-0 grid place-items-center text-sm text-muted">{{ __('agent.chart.empty') }}</p>
    @endif
  </div>
  <details class="mt-3 text-sm">
    <summary class="cursor-pointer text-ocean-600 font-semibold text-xs">{{ __('agent.chart.table') }}</summary>
    <div class="overflow-x-auto mt-2">
      <table class="w-full text-xs tabular">
        <thead class="text-muted border-b border-line">
          <tr><th class="p-2 text-start">{{ __('agent.reports.month') }}</th><th class="p-2 text-end">{{ __('agent.reports.count') }}</th>@foreach ($names as $name)<th class="p-2 text-end">{{ $name }}</th>@endforeach</tr>
        </thead>
        <tbody class="divide-y divide-line">
          @foreach ($series['labels'] as $i => $label)
            <tr><td class="p-2">{{ $label }}</td><td class="p-2 text-end">{{ $series['bookings'][$i] }}</td>@foreach (array_keys($names) as $key)<td class="p-2 text-end">{{ Format::money($series[$key][$i], 2) }}</td>@endforeach</tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </details>
  <script type="application/json" data-chart-series>{!! json_encode($series + ['colors' => $colors, 'names' => $names, 'bookingsWord' => __('agent.chart.bookings')], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) !!}</script>
</div>

@once
  @push('scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
    <script>
      (() => {
        if (!window.Chart) return;
        const rtl = document.documentElement.dir === 'rtl';
        const money = (v) => '$' + Math.round(v ?? 0).toLocaleString('en-US');
        const compact = (v) => '$' + new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(v);
        Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
        Chart.defaults.color = '#5B6B7F';
        document.querySelectorAll('[data-month-chart]').forEach((box) => {
          const s = JSON.parse(box.querySelector('[data-chart-series]').textContent);
          // No bookings in these months: the months only, no money axis of empty steps
          const empty = s.bookings.every((n) => !n);
          const bar = (key) => ({ label: s.names[key], data: s[key], backgroundColor: s.colors[key], borderColor: '#fff', borderWidth: { top: 2 }, borderRadius: 4, maxBarThickness: 44, stack: 's' });
          new Chart(box.querySelector('canvas'), {
            type: 'bar',
            data: { labels: s.labels, datasets: ['paid', 'due', 'cancelled'].map(bar) },
            options: {
              maintainAspectRatio: false, animation: false, interaction: { mode: 'index', intersect: false },
              plugins: { legend: { display: false }, tooltip: { rtl, callbacks: {
                title: (items) => items.length ? `${s.labels[items[0].dataIndex]} · ${s.bookings[items[0].dataIndex]} ${s.bookingsWord}` : '',
                label: (ctx) => `${ctx.dataset.label}: ${money(ctx.raw)}`,
              } } },
              scales: {
                x: { stacked: true, reverse: rtl, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true } },
                y: { stacked: true, beginAtZero: true, display: !empty, position: rtl ? 'right' : 'left', grid: { color: '#E2EAF2' }, ticks: { callback: compact } },
              },
            },
          });
        });
      })();
    </script>
  @endpush
@endonce
