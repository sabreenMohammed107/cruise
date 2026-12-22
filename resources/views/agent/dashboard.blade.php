{{-- Agent portal → Overview (App\Http\Controllers\Agent\DashboardController): the agent's dashboard. --}}
@extends('agent.layout')
@use('App\Support\Format')

@section('title', __('agent.dashboard.title'))

@php
  $money = fn ($usd) => Format::money($usd, 2);
  $guest = function ($booking) {
      $t = $booking->primaryTraveller();

      return $t ? trim($t->first_name.' '.$t->last_name) : $booking->contact_email;
  };
  // An amount or date inside a sentence keeps its own direction (the Arabic page would show "0.00$")
  $ltr = fn (string $text) => '<bdi dir="ltr" class="tabular">'.e($text).'</bdi>';
  $todoCount = $todo['held']->count() + $todo['balance']->count() + $todo['reconfirm']->count();
@endphp

@section('agent')
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display font-bold text-2xl sm:text-3xl">{{ __('agent.dashboard.welcome', ['name' => $agent->first_name ?: $agent->name]) }}</h1>
      <p class="text-muted mt-1">{{ __('agent.dashboard.intro') }} {{ __('agent.usd_note') }}</p>
    </div>
    <a href="{{ route('agent.reports') }}" class="btn btn-outline btn-sm"><i data-icon="chart" class="w-4 h-4"></i> {{ __('agent.dashboard.full_reports') }}</a>
  </div>

  {{-- Figures: all time, the money without the cancelled bookings (as the reports) --}}
  <div class="grid grid-cols-2 xl:grid-cols-4 gap-4 mt-6" data-dashboard-stats>
    <div class="card p-5">
      <div class="flex items-center justify-between gap-2"><p class="text-sm text-muted">{{ __('agent.dashboard.bookings') }}</p><span class="grid place-items-center w-9 h-9 rounded-xl bg-ocean-50 text-ocean-600"><i data-icon="ticket" class="w-5 h-5"></i></span></div>
      <p class="font-display font-bold text-3xl tabular mt-2" data-stat="count">{{ $count }}</p>
      <p class="text-xs text-muted mt-1">{{ __('agent.dashboard.this_month_count', ['count' => $month['count']]) }}</p>
    </div>
    <div class="card p-5">
      <div class="flex items-center justify-between gap-2"><p class="text-sm text-muted">{{ __('agent.reports.sales') }}</p><span class="grid place-items-center w-9 h-9 rounded-xl bg-ocean-50 text-ocean-600"><i data-icon="card" class="w-5 h-5"></i></span></div>
      <p class="font-display font-bold text-2xl tabular mt-2" data-stat="net">{{ $money($totals['net']) }}</p>
      <p class="text-xs text-muted mt-1">{!! __('agent.dashboard.this_month_value', ['value' => $ltr($money($month['net']))]) !!}</p>
    </div>
    <div class="card p-5">
      <div class="flex items-center justify-between gap-2"><p class="text-sm text-muted">{{ __('agent.reports.paid') }}</p><span class="grid place-items-center w-9 h-9 rounded-xl bg-[#E8F6EF] text-[#12805C]"><i data-icon="check" class="w-5 h-5"></i></span></div>
      <p class="font-display font-bold text-2xl tabular mt-2" data-stat="paid">{{ $money($totals['paid']) }}</p>
      @php $share = $totals['net'] > 0 ? min(100, round($totals['paid'] / $totals['net'] * 100)) : 0; @endphp
      <div class="h-1.5 rounded-full bg-[#F1F5F9] mt-2 overflow-hidden" aria-hidden="true"><div class="h-full rounded-full bg-[#12805C]" style="width: {{ $share }}%"></div></div>
      <p class="text-xs text-muted mt-1">{{ __('agent.dashboard.paid_share', ['percent' => $share]) }}</p>
    </div>
    <div class="card p-5">
      <div class="flex items-center justify-between gap-2"><p class="text-sm text-muted">{{ __('agent.reports.due') }}</p><span class="grid place-items-center w-9 h-9 rounded-xl bg-sun-50 text-sun-600"><i data-icon="clock" class="w-5 h-5"></i></span></div>
      <p class="font-display font-bold text-2xl tabular mt-2 {{ $totals['due'] > 0 ? 'text-sun-600' : '' }}" data-stat="due">{{ $money($totals['due']) }}</p>
      <p class="text-xs text-muted mt-1">{!! __('agent.dashboard.commission', ['value' => $ltr($money($totals['commission']))]) !!}</p>
    </div>
  </div>

  {{-- The last 6 months, and the bookings by stage --}}
  <div class="grid xl:grid-cols-[minmax(0,1fr)_360px] gap-4 mt-4">
    <section class="card p-5 min-w-0">
      <h2 class="font-display font-semibold text-lg">{{ __('agent.dashboard.sales_chart') }}</h2>
      <p class="text-xs text-muted mb-3">{{ __('agent.dashboard.sales_chart_note') }}</p>
      @include('agent.partials.month-chart', ['id' => 'dashboard', 'series' => $chart])
    </section>
    <section class="card p-5">
      <h2 class="font-display font-semibold text-lg">{{ __('agent.dashboard.by_stage') }}</h2>
      <p class="text-xs text-muted mb-4">{{ __('agent.dashboard.by_stage_note') }}</p>
      @include('agent.partials.stage-bar', ['stages' => $stages])
    </section>
  </div>

  {{-- What needs doing, and the next departures --}}
  <div class="grid xl:grid-cols-2 gap-4 mt-4">
    <section class="card p-5" data-todo>
      <div class="flex items-center justify-between gap-2">
        <h2 class="font-display font-semibold text-lg">{{ __('agent.dashboard.todo') }}</h2>
        @if ($todoCount)<span class="tag tag-sun tabular">{{ $todoCount }}</span>@endif
      </div>
      @if (! $todoCount)
        <p class="mt-4 text-sm text-muted flex items-center gap-2"><i data-icon="check" class="w-5 h-5 text-[#12805C]"></i> {{ __('agent.dashboard.todo_none') }}</p>
      @else
        <ul class="mt-3 divide-y divide-line text-sm">
          @foreach ($todo['held'] as $b)
            @php $hold = $b->holdForDisplay(); @endphp
            <li class="py-2.5 flex items-center gap-3" data-todo-item="held">
              <span class="grid place-items-center w-8 h-8 shrink-0 rounded-lg bg-[#FDECEC] text-[#B42318]"><i data-icon="clock" class="w-4 h-4"></i></span>
              <div class="min-w-0 flex-1">
                <p class="font-semibold truncate"><span class="tabular" dir="ltr">{{ $b->reference }}</span> · {{ $guest($b) }}</p>
                <p class="text-xs text-[#B42318]">{!! __('agent.dashboard.todo_held', ['date' => $ltr(Format::date($hold['until'], 'j M, H:i'))]) !!}</p>
              </div>
              <a href="{{ route('agent.bookings.show', $b) }}" class="btn btn-ghost btn-sm shrink-0">{{ __('agent.bookings.view') }}</a>
            </li>
          @endforeach
          @foreach ($todo['balance'] as $b)
            <li class="py-2.5 flex items-center gap-3" data-todo-item="balance">
              <span class="grid place-items-center w-8 h-8 shrink-0 rounded-lg bg-sun-50 text-sun-600"><i data-icon="card" class="w-4 h-4"></i></span>
              <div class="min-w-0 flex-1">
                <p class="font-semibold truncate"><span class="tabular" dir="ltr">{{ $b->reference }}</span> · {{ $guest($b) }}</p>
                <p class="text-xs text-sun-600">{!! $b->balance_due_date
                    ? __('agent.dashboard.todo_balance_by', ['amount' => $ltr($money($b->amountDue())), 'date' => $ltr(Format::date($b->balance_due_date))])
                    : __('agent.dashboard.todo_balance', ['amount' => $ltr($money($b->amountDue()))]) !!}</p>
              </div>
              <a href="{{ route('agent.bookings.show', $b) }}" class="btn btn-ghost btn-sm shrink-0">{{ __('agent.bookings.view') }}</a>
            </li>
          @endforeach
          @foreach ($todo['reconfirm'] as $b)
            <li class="py-2.5 flex items-center gap-3" data-todo-item="reconfirm">
              <span class="grid place-items-center w-8 h-8 shrink-0 rounded-lg bg-ocean-50 text-ocean-600"><i data-icon="alert" class="w-4 h-4"></i></span>
              <div class="min-w-0 flex-1">
                <p class="font-semibold truncate"><span class="tabular" dir="ltr">{{ $b->reference }}</span> · {{ $guest($b) }}</p>
                <p class="text-xs text-muted">{{ __('agent.dashboard.todo_reconfirm') }}</p>
              </div>
              <a href="{{ route('agent.bookings.show', $b) }}" class="btn btn-outline btn-sm shrink-0">{{ __('agent.dashboard.todo_reconfirm_action') }}</a>
            </li>
          @endforeach
        </ul>
      @endif
    </section>

    <section class="card p-5" data-upcoming>
      <h2 class="font-display font-semibold text-lg">{{ __('agent.dashboard.upcoming') }}</h2>
      @if ($upcoming->isEmpty())
        <p class="mt-4 text-sm text-muted">{{ __('agent.dashboard.upcoming_none') }}</p>
      @else
        <ul class="mt-3 divide-y divide-line text-sm">
          @foreach ($upcoming as $b)
            @php $days = (int) \Carbon\CarbonImmutable::today()->diffInDays($b->sailing->departure_date); @endphp
            <li class="py-2.5 flex items-center gap-3">
              <div class="w-12 shrink-0 text-center rounded-lg bg-ocean-50 py-1">
                <p class="font-display font-bold text-ocean-700 tabular leading-tight">{{ $b->sailing->departure_date->format('j') }}</p>
                <p class="text-[0.65rem] font-semibold text-ocean-600 uppercase">{{ $b->sailing->departure_date->locale(app()->getLocale())->translatedFormat('M') }}</p>
              </div>
              <div class="min-w-0 flex-1">
                <p class="font-semibold truncate">{{ $b->sailing->cruise?->tr('name') }}</p>
                <p class="text-xs text-muted truncate"><span class="tabular" dir="ltr">{{ $b->reference }}</span> · {{ $guest($b) }}</p>
              </div>
              <div class="text-end shrink-0">
                @include('agent.partials.stage', ['booking' => $b])
                <p class="text-xs text-muted mt-1 tabular">{{ trans_choice('agent.dashboard.in_days', $days, ['count' => $days]) }}</p>
              </div>
            </li>
          @endforeach
        </ul>
      @endif
    </section>
  </div>

  {{-- The latest bookings --}}
  <section class="card mt-4 overflow-hidden">
    <div class="flex items-center justify-between gap-2 p-5 pb-3">
      <h2 class="font-display font-semibold text-lg">{{ __('agent.dashboard.latest') }}</h2>
      <a href="{{ route('agent.bookings') }}" class="text-sm font-semibold text-ocean-600">{{ __('agent.dashboard.all_bookings') }}</a>
    </div>
    @if ($latest->isEmpty())
      <div class="px-5 pb-6 text-sm text-muted">
        <p>{{ __('agent.bookings.empty') }}</p>
        <a href="{{ route('cruises.index') }}" class="btn btn-primary btn-sm mt-3"><i data-icon="ship" class="w-4 h-4"></i> {{ __('agent.nav.book') }}</a>
      </div>
    @else
      <div class="overflow-x-auto">
        <table class="w-full text-sm" data-latest>
          <thead class="text-xs text-muted font-semibold bg-page/60 border-y border-line">
            <tr>
              <th class="px-5 py-2.5 text-start">{{ __('agent.bookings.reference') }}</th>
              <th class="px-3 py-2.5 text-start">{{ __('agent.bookings.cruise') }}</th>
              <th class="px-3 py-2.5 text-start">{{ __('agent.bookings.guest') }}</th>
              <th class="px-3 py-2.5 text-start">{{ __('agent.bookings.status') }}</th>
              <th class="px-3 py-2.5 text-end">{{ __('agent.bookings.total') }}</th>
              <th class="px-5 py-2.5 text-end">{{ __('agent.bookings.due') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            @foreach ($latest as $b)
              @php $cancelled = $b->stage() === 'cancelled'; @endphp
              <tr class="hover:bg-page/60 cursor-pointer" onclick="location.href='{{ route('agent.bookings.show', $b) }}'">
                <td class="px-5 py-3 font-bold tabular whitespace-nowrap" dir="ltr"><a href="{{ route('agent.bookings.show', $b) }}">{{ $b->reference }}</a></td>
                <td class="px-3 py-3">{{ $b->sailing?->cruise?->tr('name') }}</td>
                <td class="px-3 py-3">{{ $guest($b) }}</td>
                <td class="px-3 py-3">@include('agent.partials.stage', ['booking' => $b])</td>
                <td class="px-3 py-3 text-end tabular whitespace-nowrap">{{ $money($b->grand_total) }}</td>
                <td class="px-5 py-3 text-end tabular whitespace-nowrap {{ ! $cancelled && $b->amountDue() > 0 ? 'font-bold text-sun-600' : 'text-muted' }}">{{ $cancelled ? '—' : $money($b->amountDue()) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
@endsection
