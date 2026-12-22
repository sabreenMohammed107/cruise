{{-- Agent portal → Reports (App\Http\Controllers\Agent\ReportController): the agent's bookings in a period, by stage,
     the money without the cancelled ones (App\Services\AgentStatement, as Admin → Agents → View), by cruise and month. --}}
@extends('agent.layout')
@use('App\Support\Format')

@section('title', __('agent.reports.title'))

@php
  $money = fn ($usd) => Format::money($usd, 2);
  $isPreset = fn (array $range) => $from && $to && $from->isSameDay($range[0]) && $to->isSameDay($range[1]);
@endphp

@section('agent')
  <h1 class="font-display font-bold text-2xl sm:text-3xl">{{ __('agent.reports.heading') }}</h1>
  <p class="text-muted mt-1">{{ __('agent.reports.intro') }} {{ __('agent.usd_note') }}</p>

  {{-- Period: quick ones, or two dates --}}
  <div class="mt-6 flex flex-wrap items-end justify-between gap-3">
    <div class="flex flex-wrap gap-1">
      <a href="{{ route('agent.reports') }}" class="btn btn-sm {{ ! $from && ! $to ? 'btn-primary' : 'btn-ghost' }}">{{ __('agent.reports.all_time') }}</a>
      @foreach ($presets as $key => $range)
        <a href="{{ route('agent.reports', ['from' => $range[0]->toDateString(), 'to' => $range[1]->toDateString()]) }}" class="btn btn-sm {{ $isPreset($range) ? 'btn-primary' : 'btn-ghost' }}">{{ __('agent.reports.presets.'.$key) }}</a>
      @endforeach
    </div>
    <form method="GET" action="{{ route('agent.reports') }}" class="flex flex-wrap items-end gap-2">
      <div><label class="label" for="from">{{ __('agent.reports.from') }}</label><input type="date" id="from" name="from" value="{{ $from?->toDateString() }}" class="field !py-2 text-sm"></div>
      <div><label class="label" for="to">{{ __('agent.reports.to') }}</label><input type="date" id="to" name="to" value="{{ $to?->toDateString() }}" class="field !py-2 text-sm"></div>
      <button class="btn btn-outline btn-sm">{{ __('agent.reports.apply') }}</button>
    </form>
  </div>
  <p class="mt-3 text-sm font-semibold text-muted tabular" data-report-period>
    {{ $from || $to ? __('agent.reports.period', ['from' => $from ? Format::date($from) : '…', 'to' => $to ? Format::date($to) : '…']) : __('agent.reports.period_all') }}
  </p>

  {{-- Bookings by stage: the count of each (data-stat), and the same as a bar of parts --}}
  <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mt-4" data-report-stages>
    <div class="card p-4"><p class="text-sm text-muted">{{ __('agent.reports.bookings') }}</p><p class="font-display font-bold text-2xl tabular" data-stat="all">{{ $all }}</p></div>
    @foreach ($stages as $stage => $count)
      <div class="card p-4"><p class="text-sm text-muted">{{ __('agent.stages.'.$stage) }}</p><p class="font-display font-bold text-2xl tabular" data-stat="{{ $stage }}">{{ $count }}</p></div>
    @endforeach
  </div>

  {{-- Money, without the cancelled bookings --}}
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mt-3" data-report-money>
    <div class="card p-4"><p class="text-sm text-muted">{{ __('agent.reports.sales') }}</p><p class="font-display font-bold text-xl tabular" data-stat="net">{{ $money($totals['net']) }}</p><p class="text-xs text-muted mt-1">{{ __('agent.reports.active') }}: <span class="tabular">{{ $totals['count'] }}</span></p></div>
    <div class="card p-4"><p class="text-sm text-muted">{{ __('agent.reports.paid') }}</p><p class="font-display font-bold text-xl tabular text-[#12805C]" data-stat="paid">{{ $money($totals['paid']) }}</p></div>
    <div class="card p-4"><p class="text-sm text-muted">{{ __('agent.reports.due') }}</p><p class="font-display font-bold text-xl tabular {{ $totals['due'] > 0 ? 'text-sun-600' : '' }}" data-stat="due">{{ $money($totals['due']) }}</p></div>
    <div class="card p-4"><p class="text-sm text-muted">{{ __('agent.reports.commission') }}</p><p class="font-display font-bold text-xl tabular" data-stat="commission">{{ $money($totals['commission']) }}</p></div>
  </div>
  <p class="mt-2 text-xs text-muted">{{ __('agent.reports.money_note') }}</p>

  <section class="card p-5 mt-4 min-w-0">
    <h2 class="font-display font-semibold text-lg mb-3">{{ __('agent.reports.chart') }}</h2>
    @include('agent.partials.month-chart', ['id' => 'reports', 'series' => $chart, 'height' => 'h-72'])
  </section>

  @if ($all === 0)
    <p class="card p-8 mt-6 text-center text-muted">{{ __('agent.reports.empty') }}</p>
  @else
    <div class="grid xl:grid-cols-2 gap-6 mt-6">
      @foreach (['by_cruise' => [$byCruise, 'cruise'], 'by_month' => [$byMonth, 'month']] as $key => [$rows, $column])
        <section class="card overflow-x-auto" data-report-table="{{ $key }}">
          <h2 class="font-bold text-lg p-4 pb-0">{{ __('agent.reports.'.$key) }}</h2>
          <table class="w-full text-sm mt-2">
            <thead class="text-xs text-muted font-semibold border-b border-line">
              <tr>
                <th class="p-3 text-start">{{ __('agent.reports.'.$column) }}</th>
                <th class="p-3 text-end">{{ __('agent.reports.count') }}</th>
                <th class="p-3 text-end">{{ __('agent.reports.cancelled') }}</th>
                <th class="p-3 text-end">{{ __('agent.reports.net') }}</th>
                <th class="p-3 text-end">{{ __('agent.reports.paid') }}</th>
                <th class="p-3 text-end">{{ __('agent.reports.due') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line tabular">
              @foreach ($rows as $row)
                <tr>
                  <td class="p-3 font-semibold">{{ $row['label'] }}</td>
                  <td class="p-3 text-end">{{ $row['count'] }}</td>
                  <td class="p-3 text-end">{{ $row['cancelled'] }}</td>
                  <td class="p-3 text-end">{{ $money($row['net']) }}</td>
                  <td class="p-3 text-end">{{ $money($row['paid']) }}</td>
                  <td class="p-3 text-end">{{ $money($row['due']) }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </section>
      @endforeach
    </div>
  @endif
@endsection
