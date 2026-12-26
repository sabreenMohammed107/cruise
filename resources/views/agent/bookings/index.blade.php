{{-- Agent portal → Bookings (App\Http\Controllers\Agent\BookingController::index): the agent's own bookings, by stage,
     with a search on the reference, guest name and email. --}}
@extends('agent.layout')
@use('App\Support\Format')

@section('title', __('agent.bookings.title'))

@php
  $tabs = ['all' => $total] + collect(\App\Models\Booking::STAGES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all();
@endphp

@section('agent')
  <h1 class="font-display font-bold text-2xl sm:text-3xl">{{ __('agent.bookings.heading') }}</h1>
  <p class="text-muted mt-1">{{ __('agent.bookings.intro') }} {{ __('agent.usd_note') }}</p>

  <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
    <div class="flex gap-1 overflow-x-auto no-scrollbar" data-stage-tabs>
      @foreach ($tabs as $key => $count)
        @php $on = ($stage ?? 'all') === $key; @endphp
        <a href="{{ route('agent.bookings', array_filter(['stage' => $key === 'all' ? null : $key, 'q' => $search ?: null])) }}"
           class="btn btn-sm shrink-0 {{ $on ? 'btn-primary' : 'btn-ghost' }}" @if ($on) aria-current="page" @endif>
          {{ __('agent.stages.'.$key) }} <span class="tabular opacity-70">({{ $count }})</span>
        </a>
      @endforeach
    </div>
    <form method="GET" action="{{ route('agent.bookings') }}" class="flex items-center gap-2 w-full sm:w-auto" role="search">
      @if ($stage)<input type="hidden" name="stage" value="{{ $stage }}">@endif
      <input type="search" name="q" value="{{ $search }}" class="field !py-2 text-sm sm:w-72" placeholder="{{ __('agent.bookings.search') }}" aria-label="{{ __('agent.bookings.search') }}">
      <button class="btn btn-outline btn-sm shrink-0"><i data-icon="search" class="w-4 h-4"></i> {{ __('agent.bookings.search_button') }}</button>
      @if ($search)<a href="{{ route('agent.bookings', array_filter(['stage' => $stage])) }}" class="btn btn-ghost btn-sm shrink-0">{{ __('agent.bookings.clear') }}</a>@endif
    </form>
  </div>

  <div class="card mt-4 overflow-x-auto">
    @if ($bookings->isEmpty())
      <p class="p-8 text-center text-muted">{{ $stage || $search ? __('agent.bookings.empty_filtered') : __('agent.bookings.empty') }}</p>
    @else
      <table class="w-full text-sm" data-agent-bookings>
        <thead class="text-xs text-muted font-semibold border-b border-line">
          <tr class="text-start">
            <th class="p-3 text-start">{{ __('agent.bookings.reference') }}</th>
            <th class="p-3 text-start">{{ __('agent.bookings.cruise') }}</th>
            <th class="p-3 text-start">{{ __('agent.bookings.departure') }}</th>
            <th class="p-3 text-start">{{ __('agent.bookings.guest') }}</th>
            <th class="p-3 text-start">{{ __('agent.bookings.status') }}</th>
            <th class="p-3 text-end">{{ __('agent.bookings.total') }}</th>
            <th class="p-3 text-end">{{ __('agent.bookings.paid') }}</th>
            <th class="p-3 text-end">{{ __('agent.bookings.due') }}</th>
            <th class="p-3"></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          @foreach ($bookings as $booking)
            @php
              $guest = $booking->primaryTraveller();
              $cancelled = $booking->stage() === 'cancelled';
            @endphp
            <tr data-booking="{{ $booking->reference }}">
              <td class="p-3 font-bold tabular whitespace-nowrap" dir="ltr">{{ $booking->reference }}</td>
              <td class="p-3">{{ $booking->sailing?->cruise?->tr('name') }}</td>
              <td class="p-3 tabular whitespace-nowrap">{{ Format::date($booking->sailing?->departure_date) }}</td>
              <td class="p-3">{{ $guest ? trim($guest->first_name.' '.$guest->last_name) : $booking->contact_email }}</td>
              <td class="p-3">
                <div class="flex flex-wrap gap-1">
                  @include('agent.partials.stage')
                  @if ($cancelled && $booking->reconfirm_requested_at)<span class="tag tag-ocean whitespace-nowrap">{{ __('agent.bookings.reconfirm_requested') }}</span>
                  @elseif ($cancelled && $booking->reconfirm_declined_at)<span class="tag bg-[#FDF0F0] text-[#8E1F1F] whitespace-nowrap" data-reconfirm-declined-tag>{{ __('agent.bookings.reconfirm_declined') }}</span>@endif
                </div>
              </td>
              <td class="p-3 text-end tabular whitespace-nowrap">{{ Format::money($booking->grand_total, 2) }}</td>
              <td class="p-3 text-end tabular whitespace-nowrap">{{ Format::money($booking->amount_paid, 2) }}</td>
              <td class="p-3 text-end tabular whitespace-nowrap {{ ! $cancelled && $booking->amountDue() > 0 ? 'font-bold text-sun-600' : 'text-muted' }}">{{ $cancelled ? '—' : Format::money($booking->amountDue(), 2) }}</td>
              <td class="p-3 text-end"><a href="{{ route('agent.bookings.show', $booking) }}" class="btn btn-ghost btn-sm">{{ __('agent.bookings.view') }}</a></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
  </div>

  <div class="mt-4">{{ $bookings->links() }}</div>
@endsection
