@use('App\Support\Format')
{{-- Agents report (App\Reports\AgentsReport, step 44). Inside admin.reports.show. Words: lang/{en,ar}/admin_reports.php.
     Logical sides (text-start / text-end, ms-) so the page also reads right to left. --}}
@php
  $t = fn (string $k, array $r = []) => __("admin_reports.agents.$k", $r);
  $k = $kpis;
  $th = 'font-semibold p-3 whitespace-nowrap';
  $date = fn ($d) => $d ? Format::date($d) : null;
@endphp

<div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4 mt-6" data-print-cols style="--cols: 3">
  @include('admin.reports.partials.kpi', ['icon' => 'award', 'label' => $t('kpi_agents'), 'value' => number_format($k['agents']), 'change' => null,
    'hint' => $t('kpi_agents_hint')])
  @include('admin.reports.partials.kpi', ['icon' => 'check', 'label' => $t('kpi_with'), 'value' => number_format($k['with']), 'change' => null,
    'hint' => $t('kpi_with_hint', ['percent' => ($k['agents'] ? number_format($k['with'] / $k['agents'] * 100) : 0).'%'])])
  @include('admin.reports.partials.kpi', ['icon' => 'clock', 'label' => $t('kpi_without'), 'value' => number_format($k['without']), 'change' => null,
    'hint' => $t('kpi_without_hint')])
  @include('admin.reports.partials.kpi', ['icon' => 'ticket', 'label' => $t('kpi_bookings'), 'value' => number_format($k['bookings']), 'change' => null,
    'hint' => $t('kpi_bookings_hint', ['confirmed' => number_format($k['confirmed']), 'cancelled' => number_format($k['cancelled'])])])
  @include('admin.reports.partials.kpi', ['icon' => 'chart', 'label' => $t('kpi_revenue'), 'value' => Format::money($k['revenue']), 'change' => null,
    'hint' => $t('kpi_revenue_hint')])
  @include('admin.reports.partials.kpi', ['icon' => 'tag', 'label' => $t('kpi_commission'), 'value' => Format::money($k['commission']), 'change' => null,
    'hint' => $t('kpi_commission_hint')])
</div>

<section class="card overflow-hidden mt-6" data-agents-table>
  <div class="p-5 pb-3 flex flex-wrap items-end justify-between gap-2">
    <div>
      <h2 class="font-display font-semibold text-lg">{{ $t('table_title') }}</h2>
      <p class="text-xs text-muted mt-0.5">{{ $t('table_note') }}</p>
    </div>
    @if ($agents->total())
      <p class="text-xs text-muted tabular">{{ $t('showing', ['from' => $agents->firstItem(), 'to' => $agents->lastItem(), 'total' => number_format($agents->total())]) }}</p>
    @endif
  </div>
  <div class="overflow-x-auto report-table-wrap">
    <table class="w-full text-sm tabular">
      <thead class="bg-ocean-50 text-ocean-800">
        <tr>
          <th class="text-start {{ $th }}">{{ $t('col_agent') }}</th>
          <th class="text-start {{ $th }}">{{ $t('col_contact') }}</th>
          <th class="text-start {{ $th }}">{{ $t('col_activity') }}</th>
          <th class="text-end {{ $th }}">{{ $t('col_bookings') }}</th>
          <th class="text-end {{ $th }}">{{ $t('col_revenue') }}</th>
          <th class="text-end {{ $th }}">{{ $t('col_commission') }}</th>
          <th class="text-start {{ $th }}">{{ $t('col_dates') }}</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($agents as $a)
          <tr class="border-t border-line hover:bg-page align-top" data-agent-row="{{ $a['id'] }}">
            <td class="p-3">
              <a href="{{ route('admin.agents.show', $a['id']) }}" class="font-semibold text-ocean-700 hover:underline">{{ $a['name'] }}</a>
              <p class="text-xs text-muted">{{ $a['company'] ?: '—' }}@if ($a['tier']) <span class="tag tag-ocean ms-1">{{ $a['tier'] }}</span>@endif</p>
            </td>
            <td class="p-3">
              <a href="mailto:{{ $a['email'] }}" class="hover:underline break-all">{{ $a['email'] }}</a>
              @if ($a['phone'])<p class="text-xs text-muted" dir="ltr">{{ $a['phone'] }}</p>@endif
            </td>
            <td class="p-3">
              <span class="tag {{ $a['bookings'] ? 'tag-lagoon' : 'tag-white' }}">{{ $a['bookings'] ? $t('active') : $t('inactive') }}</span>
            </td>
            <td class="p-3 text-end">
              <span class="font-semibold">{{ number_format($a['bookings']) }}</span>
              @if ($a['bookings'])
                <p class="text-xs text-muted whitespace-nowrap"><span class="text-[#12805C]">{{ number_format($a['confirmed']) }} {{ $t('confirmed') }}</span> · <span class="{{ $a['cancelled'] ? 'text-[#B42318]' : '' }}">{{ number_format($a['cancelled']) }} {{ $t('cancelled') }}</span></p>
              @endif
            </td>
            <td class="p-3 text-end font-semibold whitespace-nowrap">{{ Format::money($a['revenue']) }}</td>
            <td class="p-3 text-end whitespace-nowrap">{{ Format::money($a['commission']) }}</td>
            <td class="p-3 whitespace-nowrap">
              {{ $date($a['last_booking']) ?? $t('never') }}
              <p class="text-xs text-muted">{{ $t('col_joined') }}: {{ $date($a['joined']) ?? '—' }}</p>
            </td>
          </tr>
        @empty
          <tr><td colspan="7" class="p-8 text-center text-muted">{{ $t('none') }}</td></tr>
        @endforelse
      </tbody>
      @if ($agents->total())
        {{-- Every agent matching the filters, not only this page --}}
        <tfoot class="bg-page font-bold border-t-2 border-line" data-agents-total>
          <tr>
            <td class="p-3" colspan="3">{{ trans_choice('admin_reports.agents.total_agents', $totals['rows'], ['count' => number_format($totals['rows'])]) }}</td>
            <td class="p-3 text-end">{{ number_format($totals['bookings']) }}</td>
            <td class="p-3 text-end whitespace-nowrap">{{ Format::money($totals['revenue']) }}</td>
            <td class="p-3 text-end whitespace-nowrap">{{ Format::money($totals['commission']) }}</td>
            <td class="p-3"></td>
          </tr>
        </tfoot>
      @endif
    </table>
  </div>
</section>
<div class="mt-5 no-print">{{ $agents->links() }}</div>
