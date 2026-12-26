{{-- Agent portal → one booking (App\Http\Controllers\Agent\BookingController::show): the trip, travellers, money and
     payments, and for a booking cancelled for non-payment the request to reconfirm it ($reconfirm:
     App\Services\AgentReconfirm::check(), null when it is not cancelled). --}}
@extends('agent.layout')
@use('App\Support\Format')

@section('title', __('agent.booking.title', ['ref' => $booking->reference]))

@php
  $sailing = $booking->sailing;
  $cruise = $sailing?->cruise;
  $cancelled = $booking->stage() === 'cancelled';
  $cabinName = fn ($category) => $category ? (app()->getLocale() === 'ar' ? ($category->name_ar ?: $category->name_en) : $category->name_en) : '—';
  $cairo = fn ($date) => $date?->copy()->setTimezone(config('cruise.hold_timezone', config('app.timezone')));
  $hold = $booking->holdForDisplay();
  $price = $reconfirm['price'] ?? null;
  // An amount or date inside a sentence keeps its own direction (the Arabic page would show "0.00$")
  $ltr = fn (string $text) => '<bdi dir="ltr" class="tabular">'.e($text).'</bdi>';
  $signed = fn (float $usd) => ($usd > 0 ? '+' : '').Format::money($usd, 2);
@endphp

@section('agent')
  <a href="{{ route('agent.bookings') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-ocean-600"><i data-icon="arrow-left" class="w-4 h-4 rtl:rotate-180"></i> {{ __('agent.booking.back') }}</a>

  <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
    <div>
      <h1 class="font-display font-bold text-2xl sm:text-3xl tabular" dir="ltr">{{ $booking->reference }}</h1>
      <p class="text-muted text-sm mt-1">{{ __('agent.booking.booked_on', ['date' => Format::date($booking->confirmed_at ?? $booking->created_at)]) }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      @include('agent.partials.stage')
      <a href="{{ route('booking.confirmation', $booking) }}" class="btn btn-outline btn-sm" target="_blank" rel="noopener"><i data-icon="ticket" class="w-4 h-4"></i> {{ __('agent.booking.voucher') }}</a>
    </div>
  </div>

  {{-- Reconfirm a booking cancelled for non-payment: a request to the team, who restore it --}}
  @if ($reconfirm)
    <section class="card p-5 mt-6 border-sun-400" data-reconfirm>
      <h2 class="font-bold text-lg">{{ __('agent.reconfirm.title') }}</h2>
      @if ($booking->cancelled_at)<p class="text-sm text-muted mt-1">{{ __('agent.booking.cancelled_on', ['date' => Format::date($booking->cancelled_at, 'j M Y')]) }}</p>@endif

      @if (in_array($reconfirm['reason'], ['by_staff', 'blocked'], true))
        <p class="mt-3 text-sm font-semibold" data-reconfirm-refused="{{ $reconfirm['reason'] }}">{{ __('agent.reconfirm.refused.'.$reconfirm['reason']) }}</p>
      @elseif ($reconfirm['reason'] === 'declined')
        {{-- The team declined the request (Admin → Bookings → Reconfirm requests): no new request from here --}}
        <div class="mt-3 rounded-xl bg-[#FDF0F0] p-3 text-sm text-[#8E1F1F]" data-reconfirm-declined>
          <p class="font-semibold">{!! __('agent.reconfirm.declined_on', ['date' => $ltr(Format::date($cairo($reconfirm['declinedAt']), 'j M Y, H:i'))]) !!}</p>
          @if ($reconfirm['declineReason'])
            <p class="mt-1">{{ __('agent.reconfirm.declined_reason', ['reason' => $reconfirm['declineReason']]) }}</p>
          @endif
          <p class="mt-1">{{ __('agent.reconfirm.declined_contact') }}</p>
        </div>
      @else
        <p class="mt-2 text-sm text-muted">{{ __('agent.reconfirm.intro') }}</p>

        {{-- Today's price against the booked one, and the cabins: checked again when the request is sent --}}
        @if (! $price)
          <p class="mt-3 text-sm font-semibold text-sun-600" data-reconfirm-price="unknown">{{ __('agent.reconfirm.price_unknown') }}</p>
        @elseif ($reconfirm['priceChanged'])
          <p class="mt-3 text-sm font-semibold text-sun-600 tabular" data-reconfirm-price="changed">{!! __('agent.reconfirm.price_changed', ['old' => $ltr(Format::money($price['old'], 2)), 'new' => $ltr(Format::money($price['new'], 2)), 'diff' => $ltr($signed($price['diff']))]) !!}</p>
        @else
          <p class="mt-3 text-sm font-semibold text-[#12805C] tabular" data-reconfirm-price="same">{!! __('agent.reconfirm.price_same', ['price' => $ltr(Format::money($price['new'], 2))]) !!}</p>
        @endif
        @if ($reconfirm['unavailable'])
          <p class="mt-2 text-sm font-semibold text-[#C42F2F]" data-reconfirm-unavailable>{{ __('agent.reconfirm.unavailable') }}</p>
        @endif

        @if ($reconfirm['requestedAt'])
          <p class="mt-4 rounded-xl bg-ocean-50 p-3 text-sm font-semibold text-ocean-800" data-reconfirm-requested>{!! __('agent.reconfirm.requested_on', ['date' => $ltr(Format::date($cairo($reconfirm['requestedAt']), 'j M Y, H:i'))]) !!}</p>
        @elseif ($reconfirm['canRequest'])
          <form method="POST" action="{{ route('agent.bookings.reconfirm', $booking) }}" class="mt-4 grid gap-3 max-w-xl" data-reconfirm-form>
            @csrf
            @if ($reconfirm['priceChanged'])
              <label class="flex items-start gap-3 cursor-pointer text-sm">
                <input type="checkbox" name="accept_price_change" value="1" class="mt-0.5 w-4 h-4 accent-ocean-600" required @checked(old('accept_price_change'))>
                <span>{!! __('agent.reconfirm.accept', ['new' => $ltr(Format::money($price['new'], 2))]) !!}</span>
              </label>
            @endif
            <div>
              <label class="label" for="note">{{ __('agent.reconfirm.note') }}</label>
              <textarea id="note" name="note" rows="2" maxlength="1000" class="field">{{ old('note') }}</textarea>
            </div>
            <div><button class="btn btn-primary btn-sm"><i data-icon="check" class="w-4 h-4"></i> {{ __('agent.reconfirm.submit') }}</button></div>
          </form>
        @endif
      @endif
    </section>
  @endif

  <div class="grid lg:grid-cols-[minmax(0,1fr)_340px] gap-6 mt-6 items-start">
    <div class="grid gap-6 min-w-0">
      <section class="card p-5">
        <h2 class="font-bold text-lg">{{ __('agent.booking.details') }}</h2>
        <p class="mt-2 font-semibold">{{ $cruise?->tr('name') }}</p>
        <dl class="mt-3 grid sm:grid-cols-2 gap-x-6 gap-y-2 text-sm">
          <div><dt class="text-xs text-muted font-semibold">{{ __('agent.booking.ship') }}</dt><dd>{{ $cruise?->ship?->tr('name') }}</dd></div>
          <div><dt class="text-xs text-muted font-semibold">{{ __('agent.booking.sailing') }}</dt><dd class="tabular" dir="ltr">{{ $sailing?->code }}</dd></div>
          <div><dt class="text-xs text-muted font-semibold">{{ __('agent.booking.departure') }}</dt><dd class="tabular">{{ Format::date($sailing?->departure_date) }}</dd></div>
          <div><dt class="text-xs text-muted font-semibold">{{ __('agent.booking.return') }}</dt><dd class="tabular">{{ Format::date($sailing?->return_date) }}@if ($cruise?->nights) · {{ __('agent.booking.nights', ['count' => $cruise->nights]) }}@endif</dd></div>
        </dl>

        <h3 class="font-semibold mt-5 text-sm">{{ __('agent.booking.cabins') }}</h3>
        <ul class="mt-2 grid gap-1 text-sm">
          @forelse ($booking->cabins as $cabin)
            @php $g = $cabin->guestCounts(); @endphp
            <li class="flex flex-wrap justify-between gap-2"><span>{{ $cabin->position }}. {{ $cabinName($cabin->cabinCategory) }}</span><span class="text-muted">{{ __('agent.booking.cabin_guests', ['adults' => $g['adult'], 'children' => $g['child'], 'infants' => $g['infant']]) }}</span></li>
          @empty
            @php $g = $booking->guestCounts(); @endphp
            <li class="flex flex-wrap justify-between gap-2"><span>{{ $cabinName($booking->cabinCategory) }}</span><span class="text-muted">{{ __('agent.booking.cabin_guests', ['adults' => $g['adult'], 'children' => $g['child'], 'infants' => $g['infant']]) }}</span></li>
          @endforelse
        </ul>
      </section>

      <section class="card p-5">
        <h2 class="font-bold text-lg">{{ __('agent.booking.travellers') }}</h2>
        <ul class="mt-3 divide-y divide-line text-sm">
          @foreach ($booking->travellers as $t)
            <li class="py-2 flex flex-wrap justify-between gap-2"><span class="font-semibold">{{ trim($t->first_name.' '.$t->last_name) }}</span><span class="text-muted tabular">{{ Format::date($t->date_of_birth) }} · {{ $t->nationality }}</span></li>
          @endforeach
        </ul>
        <h3 class="font-semibold mt-5 text-sm">{{ __('agent.booking.contact') }}</h3>
        <p class="mt-1 text-sm" dir="ltr">{{ $booking->contact_email }} · {{ trim($booking->contact_dial.' '.$booking->contact_phone) }}</p>
      </section>
    </div>

    <div class="grid gap-6">
      <section class="card p-5" data-booking-money>
        <h2 class="font-bold text-lg">{{ __('agent.booking.money') }}</h2>
        <dl class="mt-3 grid gap-2 text-sm tabular">
          <div class="flex justify-between gap-3"><dt>{{ __('agent.booking.total') }}</dt><dd class="font-bold">{{ Format::money($booking->grand_total, 2) }}</dd></div>
          @if ((float) $booking->agent_discount_total > 0)
            <div class="flex justify-between gap-3 text-muted"><dt>{{ __('agent.booking.commission') }}</dt><dd>{{ Format::money($booking->agent_discount_total, 2) }}</dd></div>
          @endif
          <div class="flex justify-between gap-3"><dt>{{ __('agent.booking.paid') }}</dt><dd>{{ Format::money($booking->amount_paid, 2) }}</dd></div>
          @unless ($cancelled)
            <div class="flex justify-between gap-3 border-t border-line pt-2"><dt class="font-semibold">{{ __('agent.booking.due') }}</dt><dd class="font-bold {{ $booking->amountDue() > 0 ? 'text-sun-600' : '' }}">{{ Format::money($booking->amountDue(), 2) }}</dd></div>
          @endunless
        </dl>
        @if (! $cancelled && $hold)
          <p class="mt-3 text-sm font-semibold text-sun-600">{!! __('agent.booking.held_until', ['date' => $ltr(Format::date($hold['until'], 'j M Y, H:i'))]) !!}</p>
        @elseif (! $cancelled && $booking->balance_due_date && $booking->amountDue() > 0)
          <p class="mt-3 text-sm font-semibold text-sun-600">{!! __('agent.booking.balance_due', ['date' => $ltr(Format::date($booking->balance_due_date))]) !!}</p>
        @endif
        <p class="mt-3 text-xs text-muted">{{ __('agent.usd_note') }}</p>
      </section>

      <section class="card p-5">
        <h2 class="font-bold text-lg">{{ __('agent.booking.payments') }}</h2>
        @if ($booking->payments->isEmpty())
          <p class="mt-2 text-sm text-muted">{{ __('agent.booking.no_payments') }}</p>
        @else
          <ul class="mt-3 divide-y divide-line text-sm">
            @foreach ($booking->payments as $payment)
              @php $refund = $payment->type === \App\Enums\PaymentType::Refund; @endphp
              <li class="py-2 flex justify-between gap-3">
                <span>{{ Format::date($payment->received_at) }} · {{ __('agent.booking.methods.'.$payment->method?->value) }}@if ($refund) · {{ __('agent.booking.refund') }}@endif</span>
                <span class="tabular font-semibold {{ $refund ? 'text-[#C42F2F]' : '' }}">{{ $refund ? '−' : '' }}{{ Format::money($payment->amount, 2) }}</span>
              </li>
            @endforeach
          </ul>
        @endif
      </section>
    </div>
  </div>
@endsection
