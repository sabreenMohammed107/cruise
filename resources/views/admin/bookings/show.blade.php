@extends('layouts.admin')
@use('App\Support\Format')

@php
  $sailing = $booking->sailing;
  $cruise = $sailing->cruise;
  $quote = $booking->price_snapshot ?? [];
  $cancelled = $booking->status === \App\Enums\BookingStatus::Cancelled;
  // Payments and the admin discount (step 46): words in lang/{en,ar}/admin_payments.php
  $pt = fn (string $k, array $r = []) => __("admin_payments.$k", $r);
  $due = $booking->amountDue();
  $paidInFull = $booking->isPaidInFull();
  $percent = $booking->admin_discount_type === \App\Enums\AdminDiscountType::Percentage;
  // " (5%)" after "Admin discount" for a percentage
  $discountLabel = $booking->hasAdminDiscount() && $percent ? ' ('.rtrim(rtrim(number_format((float) $booking->admin_discount_value, 2), '0'), '.').'%)' : '';
  $canDiscount = ! $cancelled && auth()->user()->can('discount-bookings');
  // Payments are refused once paid in full; refunds stay possible (BookingPayments::record())
  $refundOnly = $paidInFull && ! $cancelled;
  // The sailing has departed (today or earlier, as for restoring): nothing is recorded, no payment, no refund. Only
  // an admin can still accept a late payment, while something is due: "Accept a late payment" shows its form.
  $departed = $sailing->hasDeparted();
  $departedOn = $sailing->departure_date?->format('j M Y') ?? '—';
  $canLatePay = $departed && $due > 0 && auth()->user()->can('late-payments');
  // Pressed already (the form came back with an error): stays open
  $lateOpen = $canLatePay && old('late_payment');
  $received = max(0, round((float) $booking->amount_paid, 2));
  // The discount dialog's preview messages (same words as BookingPayments)
  $discountWords = [
      'paid' => $pt('discount.preview_paid'),
      'positive' => $pt('errors.discount_positive'),
      'percent' => $pt('errors.percent_max'),
      'whole' => $pt('errors.discount_too_much', ['total' => '__TOTAL__']),
      'below' => $pt('errors.below_received', ['net' => '__NET__', 'received' => '__RECEIVED__', 'max' => '__MAX__']),
  ];
  // Restoring (BookingService::restorePrice()): today's price, null when it can't be worked out. A change, up or
  // down, is approved in its dialog first; the server refuses it without that approval
  $restorePrice = $restore['price'] ?? null;
  $restorePriceChanged = $cancelled && $restorePrice && $restorePrice['changed'];
  $signedMoney = fn (float $usd) => ($usd > 0 ? '+' : '').Format::money($usd, 2);
  // The agent asked to reconfirm it and the team has not answered yet (Admin → Bookings → Reconfirm requests)
  $reconfirmPending = $booking->hasPendingReconfirm();
  $cairoTime = fn ($date) => Format::date($date->copy()->setTimezone(config('cruise.hold_timezone')), 'j M Y, H:i');
@endphp

@section('title', 'Booking '.$booking->reference)

@section('content')
  <nav class="text-sm text-muted mb-3" aria-label="Breadcrumb"><a href="{{ route('admin.bookings.index') }}" class="hover:text-ocean-600">Bookings</a> <span class="mx-1">/</span>
    @if ($reconfirmPending)<a href="{{ route('admin.bookings.index', ['stage' => 'reconfirm']) }}" class="hover:text-ocean-600">Reconfirm requests</a> <span class="mx-1">/</span>@endif
    <span class="text-ink">{{ $booking->reference }}</span></nav>

  <div class="flex flex-wrap items-start justify-between gap-4">
    <div>
      <h1 class="font-display font-bold text-2xl sm:text-3xl tabular">{{ $booking->reference }}</h1>
      <div class="mt-2 flex flex-wrap gap-1.5">@include('admin.partials.badge', ['status' => $booking])@include('admin.partials.badge', ['status' => $booking->payment_status])@include('admin.partials.currency-tag')@if ($reconfirmPending)<span class="tag tag-sun" data-reconfirm-badge><i data-icon="alert" class="w-3.5 h-3.5"></i> Reconfirm requested</span>@endif</div>
      {{-- Nothing paid yet: cancelled automatically when the hold is over (App\Services\UnpaidBookings) --}}
      @if ($hold = $booking->holdForDisplay())
        <p class="mt-2 text-sm font-semibold text-sun-600"><i data-icon="clock" class="w-4 h-4 inline -mt-0.5"></i> Held {{ $hold['hours'] }} hours{{ $hold['restored'] ? ' again since it was restored on '.\App\Support\Format::date($booking->restored_at->copy()->setTimezone(config('cruise.hold_timezone')), 'j M Y, H:i') : '' }}, until {{ \App\Support\Format::date($hold['until'], 'j M Y, H:i') }} Cairo time: cancelled automatically if nothing is paid by then.</p>
      @elseif ($booking->restored_at && ! $cancelled)
        <p class="mt-2 text-sm text-muted">Restored on {{ \App\Support\Format::date($booking->restored_at->copy()->setTimezone(config('cruise.hold_timezone')), 'j M Y, H:i') }} Cairo time.</p>
      @endif
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="{{ route('booking.confirmation', $booking) }}" target="_blank" class="btn btn-outline btn-sm"><i data-icon="download" class="w-4 h-4"></i> Guest voucher</a>
      <a href="https://wa.me/{{ ltrim($booking->contact_dial, '+') }}{{ $booking->contact_phone }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm"><i data-icon="chat" class="w-4 h-4"></i> WhatsApp guest</a>
      {{-- Cancel booking (with its confirm dialog): admins only, gate cancel-bookings (step 37) --}}
      @if (! $cancelled && auth()->user()->can('cancel-bookings'))
        <form method="POST" action="{{ route('admin.bookings.cancel', $booking) }}" onsubmit="return confirm('Cancel booking {{ $booking->reference }}? The guest is not notified automatically.')">
          @csrf
          <button class="btn btn-ghost btn-sm text-[#C42F2F]"><i data-icon="x" class="w-4 h-4"></i> Cancel booking</button>
        </form>
      @endif
    </div>
  </div>

  {{-- Restore a cancelled booking to confirmed (e.g. cancelled for non-payment, then paid): the same people as
       cancelling, gate cancel-bookings. $restore: BookingService::restoreProblems(), null for everyone else. --}}
  {{-- The agent asked to reconfirm it from the agent portal (App\Services\AgentReconfirm). Admins (gate
       cancel-bookings) answer here: "Approve & restore" restores it (the same restore form and price dialog as below),
       "Decline request" keeps it cancelled and tells the agent in their portal, with an optional reason. Either way
       it leaves Admin → Bookings → Reconfirm requests. --}}
  @if ($reconfirmPending)
    @php($canRestoreNow = $restore && ! $restore['blocking'])
    <div class="mt-5 rounded-2xl border border-sun-400 bg-sun-50 p-4 text-sm" data-reconfirm-request>
      <p class="font-bold text-sun-600"><i data-icon="alert" class="w-4 h-4 inline -mt-0.5"></i> {{ $booking->agent?->company_name ?: ($booking->agent?->name ?? 'The agent') }} asked to reconfirm this booking on {{ $cairoTime($booking->reconfirm_requested_at) }} Cairo time.</p>
      @if ($booking->reconfirm_request_note)
        <p class="mt-1">Their note: “{{ $booking->reconfirm_request_note }}”</p>
      @endif
      @if ($restore && $restore['blocking'])
        <p class="mt-1 font-semibold text-[#8E1F1F]">It can't be restored any more: {{ implode(' ', $restore['blocking']) }} Decline the request to let the agent know.</p>
      @elseif ($restorePriceChanged)
        <p class="mt-1 font-semibold tabular" data-reconfirm-price="changed">Today's price is not the booked price: {{ Format::money($restorePrice['old'], 2) }} then, {{ Format::money($restorePrice['new'], 2) }} today ({{ $signedMoney($restorePrice['diff']) }}). Approving asks you to confirm the new price.</p>
      @elseif ($restore && $restorePrice)
        <p class="mt-1 font-semibold text-[#12805C] tabular" data-reconfirm-price="same">Today's price is the booked price: {{ Format::money($restorePrice['new'], 2) }}.</p>
      @endif
      <p class="mt-1 text-muted">{{ $restore ? 'Approving restores it to confirmed and emails the guest and the agent. Declining keeps it cancelled and emails the agent, with your reason.' : 'An admin approves (restores) or declines it.' }} The team notes record the price the agent saw.</p>

      @if ($restore)
        <div class="mt-3 flex flex-wrap items-start gap-2" data-reconfirm-actions>
          @if ($canRestoreNow)
            {{-- Submits the restore form below (its "Restore anyway" tick and price dialog included) --}}
            @if ($restorePriceChanged)
              <button type="button" class="btn btn-primary btn-sm" data-restore-price-open data-reconfirm-approve><i data-icon="check" class="w-4 h-4"></i> Approve &amp; restore</button>
            @else
              <button form="restore-form" class="btn btn-primary btn-sm" data-reconfirm-approve><i data-icon="check" class="w-4 h-4"></i> Approve &amp; restore</button>
            @endif
          @endif
          <details class="group" @if ($errors->has('decline_reason')) open @endif>
            <summary class="list-none cursor-pointer [&::-webkit-details-marker]:hidden" data-reconfirm-decline-open><span class="btn btn-ghost btn-sm text-[#C42F2F]"><i data-icon="x" class="w-4 h-4"></i> Decline request</span></summary>
            <form method="POST" action="{{ route('admin.bookings.reconfirm.decline', $booking) }}" class="mt-2 grid gap-2 w-[min(100%,28rem)]" data-reconfirm-decline
                  onsubmit="return confirm('Decline the reconfirm request for booking {{ $booking->reference }}? It stays cancelled and the agent is emailed that it was declined.')">
              @csrf
              <label for="decline_reason" class="label !mb-0">Reason for the agent (optional)</label>
              <textarea id="decline_reason" name="decline_reason" rows="2" maxlength="1000" class="field" placeholder="e.g. The cabins are sold out on this sailing.">{{ old('decline_reason') }}</textarea>
              @error('decline_reason')<p class="text-xs font-semibold text-[#C42F2F]">{{ $message }}</p>@enderror
              <div><button class="btn btn-outline btn-sm text-[#C42F2F]">Decline request</button></div>
            </form>
          </details>
        </div>
      @endif
    </div>
  @elseif ($cancelled && $booking->reconfirm_declined_at)
    {{-- Declined earlier: the agent can't ask again; restoring it still works and clears this --}}
    <div class="mt-5 rounded-2xl border border-line bg-page/60 p-4 text-sm" data-reconfirm-declined>
      <p class="font-semibold">The agent's reconfirm request was declined on {{ $cairoTime($booking->reconfirm_declined_at) }} Cairo time.</p>
      <p class="mt-1 text-muted">{{ $booking->reconfirm_decline_reason ? 'Reason given to the agent: “'.$booking->reconfirm_decline_reason.'”' : 'No reason was given.' }}</p>
    </div>
  @endif

  @if ($cancelled && $restore)
    <div class="mt-5 rounded-2xl border border-line bg-page/60 p-4 text-sm" data-restore>
      <p class="font-bold">This booking is cancelled{{ $booking->cancelled_at ? ' since '.Format::date($booking->cancelled_at, 'j M Y, H:i') : '' }}.</p>
      @if ($restore['blocking'])
        <p class="mt-1 text-muted">It can't be restored: {{ implode(' ', $restore['blocking']) }}</p>
      @else
        <p class="mt-1 text-muted">If the guest has paid or wants to keep it after all, restore it: it becomes confirmed again and its cabins are taken back. Record the payment below as well.</p>
        {{-- Step 57: the new hold and the email --}}
        <p class="mt-1 text-muted">The guest is emailed that it is active again{{ $booking->isAgentBooking() ? ' (the agent too)' : '' }}. With nothing paid, it is held for {{ (int) config('cruise.hold_hours') }} hours from the restore and cancelled automatically again if still unpaid by then.</p>
        @if ($restore['availability'])
          <ul class="mt-2 list-disc ps-5 font-semibold text-sun-600">
            @foreach ($restore['availability'] as $problem)<li>{{ $problem }}</li>@endforeach
          </ul>
        @endif
        @if ($restorePriceChanged)
          <p class="mt-2 font-semibold text-sun-600 tabular" data-restore-price-note>The price has changed since it was booked: {{ Format::money($restorePrice['old'], 2) }} then, {{ Format::money($restorePrice['new'], 2) }} today ({{ $signedMoney($restorePrice['diff']) }}). You will be asked to approve the new price before it is restored.</p>
        @elseif (! $restorePrice)
          <p class="mt-2 text-muted">Today's price can't be worked out (a cabin type is no longer offered on this sailing): restored, it keeps its price.</p>
        @endif
        <form method="POST" action="{{ route('admin.bookings.restore', $booking) }}" id="restore-form" class="mt-3 flex flex-wrap items-center gap-3"
              @unless ($restorePriceChanged) onsubmit="return confirm('Restore booking {{ $booking->reference }}? It becomes active (confirmed) again, its cabins are taken back and the guest is emailed. With nothing paid it is held {{ (int) config('cruise.hold_hours') }} hours from now.')" @endunless>
          @csrf
          @if ($restore['availability'])
            <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="override_availability" value="1" required> Restore anyway</label>
          @endif
          @if ($restorePriceChanged)
            {{-- The price the admin approves in the dialog: refused if it is no longer today's when the form arrives --}}
            <input type="hidden" name="expected_total" value="{{ number_format($restorePrice['new'], 2, '.', '') }}">
            <button type="button" class="btn btn-outline btn-sm" data-restore-price-open><i data-icon="check" class="w-4 h-4"></i> {{ $reconfirmPending ? 'Approve & restore' : 'Restore booking' }}</button>
          @else
            <button class="btn btn-outline btn-sm"><i data-icon="check" class="w-4 h-4"></i> {{ $reconfirmPending ? 'Approve & restore' : 'Restore booking' }}</button>
          @endif
        </form>
      @endif
    </div>
  @endif

  @if ($booking->inDisplayCurrency())
    {{-- The guest's voucher and email show this currency only (no rate, no USD amount, step 62): quote the same
         figure when arranging payment. The rate is shown here and to staff only. --}}
    <div class="mt-5 rounded-2xl border border-[#5B2A86]/25 bg-[#F1E9FB] p-4 text-sm text-[#3E1C5C]" role="note">
      <p class="font-bold">The guest booked in {{ $booking->display_currency === 'EGP' ? 'Egyptian pounds' : $booking->display_currency }} ({{ $booking->display_currency }})</p>
      <p class="mt-1 tabular">Their voucher, emails and account show only <b>{{ $booking->money($booking->grand_total) }}</b>, without an exchange rate or a USD amount.
        Booked at 1 USD = {{ number_format((float) $booking->exchange_rate, 2) }} {{ $booking->display_currency }} on the booking day (staff only).
        Amounts on this page and payments are in USD: total <b>{{ Format::money($booking->grand_total) }}</b>@if (! $cancelled && $booking->amountDue() > 0), still due <b>{{ Format::money($booking->amountDue()) }}</b> ({{ $booking->money($booking->amountDue()) }})@endif.</p>
    </div>
  @endif

  <div class="grid xl:grid-cols-[1fr_380px] gap-6 mt-6 items-start">
    <div class="grid gap-6 min-w-0">
      {{-- Trip --}}
      <section class="card p-5 sm:p-6">
        <h2 class="font-display font-semibold text-lg mb-4">Trip</h2>
        <dl class="grid grid-cols-2 sm:grid-cols-3 gap-5 text-sm">
          @foreach ([
              'Cruise' => $cruise->name,
              'Sailing' => $sailing->code,
              'Ship' => $cruise->ship->name,
              'Departs' => Format::date($sailing->departure_date, 'D j M Y').', '.$cruise->departure_port,
              'Returns' => Format::date($sailing->return_date, 'D j M Y').', '.$cruise->arrival_port,
              ($booking->cabins->count() > 1 ? 'Cabins ('.$booking->cabins->count().')' : 'Cabin') => $booking->cabinSummary(),
              'Guests' => Format::guests($booking->adults, $booking->children, $booking->infants),
              'Booked' => Format::date($booking->confirmed_at, 'j M Y, H:i'),
              'Account' => $booking->user?->email ?? 'Guest checkout',
              // Agent (company · type at booking time) or B2C
              'Channel' => $booking->isAgentBooking()
                  ? 'Agent · '.($booking->agent?->company_name ?: ($booking->agent?->name ?? 'deleted account')).($booking->agentTier ? ' · '.$booking->agentTier->name : '')
                  : 'B2C customer',
          ] as $label => $value)
            <div><dt class="text-xs font-semibold text-muted">{{ $label }}</dt><dd class="font-bold mt-0.5">{{ $value }}</dd></div>
          @endforeach
        </dl>
      </section>

      {{-- The packages of the sailing (Admin → Cruises → Packages): shown to the guest on the voucher, not priced --}}
      @if ($packages->isNotEmpty())
        <section class="card p-5 sm:p-6" id="booking-packages">
          <div class="flex flex-wrap items-baseline justify-between gap-2 mb-4">
            <h2 class="font-display font-semibold text-lg">Packages</h2>
            <span class="text-xs text-muted">Information only · not in the price</span>
          </div>
          <div class="grid sm:grid-cols-2 gap-4 text-sm">
            @foreach ($packages as $package)
              <div class="rounded-xl border border-line p-4">
                <p class="font-bold">{{ $package->name }}</p>
                <ul class="mt-2 grid gap-1.5">
                  @foreach ((array) $package->items as $item)
                    <li class="flex gap-2"><i data-icon="check" class="w-4 h-4 mt-0.5 shrink-0 text-lagoon-600"></i><span>{{ $item }}</span></li>
                  @endforeach
                </ul>
                @if (filled($package->note))<p class="mt-2 text-xs font-semibold text-muted">{{ $package->note }}</p>@endif
              </div>
            @endforeach
          </div>
        </section>
      @endif

      {{-- Travellers --}}
      <section class="card p-5 sm:p-6">
        <h2 class="font-display font-semibold text-lg mb-4">Travellers</h2>
        <ul class="divide-y divide-line text-sm">
          @foreach ($booking->travellers as $t)
            {{-- several cabins (step 15): a heading before each cabin's travellers --}}
            @if ($booking->cabins->count() > 1 && ($loop->first || $booking->travellers[$loop->index - 1]->booking_cabin_id !== $t->booking_cabin_id))
              @php($c = $booking->cabins->firstWhere('id', $t->booking_cabin_id))
              <li class="pt-4 pb-1 first:pt-0 text-xs font-bold text-muted">Cabin {{ $c?->position }} · {{ $c?->cabinCategory->name_en }} ({{ $c ? Format::guests($c->adults, $c->children, $c->infants) : '' }})</li>
            @endif
            <li class="py-3 first:pt-0 last:pb-0 flex flex-wrap items-start justify-between gap-3">
              <div>
                <p class="font-bold">{{ $t->first_name }} {{ $t->last_name }} @if ($t->is_primary)<span class="text-xs font-semibold text-lagoon-600 ms-1">Primary guest</span>@endif</p>
                <p class="text-muted">Born {{ Format::date($t->date_of_birth) }} ({{ intdiv(app(\App\Services\AgeBandValidator::class)->monthsAt($t->date_of_birth, $sailing->departure_date), 12) }} on departure), {{ ucfirst($t->gender->value) }}, {{ $t->nationality }}</p>
              </div>
              <span class="tag tag-ocean">{{ ucfirst($t->band->value) }} {{ $t->slot }}</span>
            </li>
          @endforeach
        </ul>
        <div class="mt-5 pt-4 border-t border-line text-sm flex flex-wrap gap-x-6 gap-y-1">
          <span class="inline-flex items-center gap-1.5"><i data-icon="mail" class="w-4 h-4 text-muted"></i><a href="mailto:{{ $booking->contact_email }}" class="hover:underline">{{ $booking->contact_email }}</a></span>
          <span class="inline-flex items-center gap-1.5 tabular" dir="ltr"><i data-icon="phone" class="w-4 h-4 text-muted"></i><a href="tel:{{ $booking->contact_dial }}{{ $booking->contact_phone }}" class="hover:underline">{{ $booking->contact_dial }} {{ $booking->contact_phone }}</a></span>
        </div>
      </section>

      {{-- Price --}}
      <section class="card p-5 sm:p-6">
        <h2 class="font-display font-semibold text-lg mb-4">Price at booking</h2>
        <table class="w-full text-sm tabular">
          <tbody>
            @foreach ($quote['lines'] ?? [] as $line)
              @if (count($quote['cabins'] ?? []) > 1 && ($loop->first || ($quote['lines'][$loop->index - 1]['cabin'] ?? null) !== ($line['cabin'] ?? null)))
                @php($part = collect($quote['cabins'])->firstWhere('position', $line['cabin'] ?? 1))
                <tr class="border-b border-line bg-page"><td class="py-2 font-bold" colspan="3">Cabin {{ $part['position'] ?? '' }} · {{ $part['name'] ?? '' }} <span class="font-normal text-muted">({{ Format::guests($part['guests']['adult'] ?? 0, $part['guests']['child'] ?? 0, $part['guests']['infant'] ?? 0) }}@if ((float) ($part['fees'] ?? 0) > 0), port taxes {{ Format::money($part['fees']) }}@endif)</span></td></tr>
              @endif
              <tr class="border-b border-line"><td class="py-2">{{ $line['label'] ?? ucfirst($line['band']) }}</td><td class="text-end">{{ Format::money($line['unit']) }} × {{ $line['qty'] }}</td><td class="text-end font-bold">{{ Format::money($line['total']) }}</td></tr>
            @endforeach
            {{-- Port & departure taxes (Admin → Port taxes); 0 for bookings made while there were none --}}
            @if ((float) $booking->fees_total > 0)
              <tr class="border-b border-line"><td class="py-2">Port &amp; departure taxes</td><td class="text-end">@if ((float) ($quote['portTax'] ?? 0) > 0){{ Format::money($quote['portTax']) }} × {{ (int) round($booking->fees_total / $quote['portTax']) }}@endif</td><td class="text-end font-bold">{{ Format::money($booking->fees_total) }}</td></tr>
            @endif
            {{-- Agent booking: the lines above are already at the agent rate --}}
            @if ((float) $booking->agent_discount_total)
              <tr class="border-b border-line text-[#12805C]"><td class="py-2">Agent commission{{ isset($quote['agent']['percent']) ? ' ('.rtrim(rtrim(number_format($quote['agent']['percent'], 2), '0'), '.').'%)' : '' }} <span class="block text-xs">Original price {{ Format::money($quote['agent']['publicFare'] ?? 0) }}, already taken off the prices above</span></td><td></td><td class="text-end font-bold">{{ Format::money($booking->agent_discount_total) }}</td></tr>
            @endif
            @foreach ($quote['offers'] ?? [] as $offer)
              <tr class="border-b border-line text-[#12805C]"><td class="py-2">Offer: {{ $offer['name'] }} <span class="block text-xs">{{ \App\Enums\OfferTarget::tryFrom($offer['target'] ?? 'fare')?->label() }}</span></td><td></td><td class="text-end font-bold">− {{ Format::money($offer['discount']) }}</td></tr>
            @endforeach
            @if ((float) $booking->discount_total)
              {{-- Step 48: a flash offer / happy-hour code is marked, with what it gave (e.g. EGP 150 at the booking's rate) --}}
              @php($promoSnap = $quote['promo'] ?? [])
              <tr class="border-b border-line text-[#12805C]"><td class="py-2">Discount ({{ $promoSnap['code'] ?? $booking->promoCode?->code }})
                @if (! empty($promoSnap['flash']))<span class="ms-1 inline-flex items-center rounded-full bg-[#FFF4E5] px-2 py-0.5 text-[11px] font-bold text-[#DD7A06]" data-flash-promo>Flash offer</span>@endif
                @if (($promoSnap['currency'] ?? 'USD') !== 'USD' && ($promoSnap['type'] ?? '') === 'fixed')<span class="block text-xs">{{ $promoSnap['currency'] }} {{ rtrim(rtrim(number_format((float) $promoSnap['value'], 2), '0'), '.') }} = {{ Format::money($promoSnap['valueUsd'] ?? 0) }} at booking</span>@endif
              </td><td></td><td class="text-end font-bold">− {{ Format::money($booking->discount_total) }}</td></tr>
            @endif
            {{-- Admin discount given after booking (step 46): the total before it, the discount, then the net total --}}
            @if ($booking->hasAdminDiscount())
              <tr class="border-b border-line"><td class="py-2 font-bold">{{ $pt('total_before') }}</td><td></td><td class="text-end font-bold">{{ Format::money($booking->totalBeforeAdminDiscount(), 2) }}</td></tr>
              <tr class="border-b border-line text-[#12805C]" data-admin-discount-line><td class="py-2">{{ $pt('admin_discount') }}{{ $discountLabel }} <span class="block text-xs">{{ $booking->admin_discount_reason }}</span></td><td></td><td class="text-end font-bold">− {{ Format::money($booking->admin_discount_amount, 2) }}</td></tr>
            @endif
            <tr><td class="pt-3 font-bold text-base">{{ $booking->hasAdminDiscount() ? $pt('net_total') : $pt('total') }} @if ((float) $booking->fees_total <= 0)<span class="block text-xs font-semibold text-lagoon-600">Tax included</span>@endif</td><td></td><td class="pt-3 text-end font-display font-bold text-xl text-ocean-800">{{ Format::money($booking->grand_total, $booking->hasAdminDiscount() ? 2 : 0) }}</td></tr>
          </tbody>
        </table>
        @if ($booking->inDisplayCurrency())
          <p class="text-xs font-semibold text-[#5B2A86] mt-2 text-end tabular">Guest saw {{ $booking->money($booking->grand_total) }} (1 USD = {{ number_format((float) $booking->exchange_rate, 2) }} {{ $booking->display_currency }})</p>
        @endif
      </section>

      {{-- Notes --}}
      <form method="POST" action="{{ route('admin.bookings.update', $booking) }}" class="card p-5 sm:p-6">
        @csrf @method('PATCH')
        <label for="admin_notes" class="font-display font-semibold text-lg">Team notes</label>
        <p class="text-sm text-muted">Only visible to admins.</p>
        <textarea id="admin_notes" name="admin_notes" rows="3" class="field mt-3">{{ old('admin_notes', $booking->admin_notes) }}</textarea>
        <div class="mt-3 flex justify-end"><button class="btn btn-outline btn-sm">Save notes</button></div>
      </form>
    </div>

    {{-- Payments --}}
    <aside class="grid gap-6 xl:sticky xl:top-[88px]">
      {{-- Assigned to: admins and supervisors choose any admin, supervisor or seller; a seller sees it --}}
      <section class="card p-5">
        <h2 class="font-display font-semibold text-lg">Assigned to</h2>
        @can('assign-bookings')
          <form method="POST" action="{{ route('admin.bookings.seller', $booking) }}" class="mt-3 flex gap-2">
            @csrf @method('PATCH')
            <label for="seller_id" class="sr-only">Assigned to</label>
            <select id="seller_id" name="seller_id" class="field !py-2">
              <option value="">Unassigned</option>
              @include('admin.bookings.assignee-options', ['selected' => $booking->seller_id, 'assignedUser' => $booking->seller])
            </select>
            <button class="btn btn-primary btn-sm shrink-0">Save</button>
          </form>
          @error('seller_id')<p class="err show">{{ $message }}</p>@enderror
          <p class="text-xs text-muted mt-2">Any admin, supervisor or seller. A seller sees only the bookings assigned to them.</p>
        @else
          <p class="mt-2 font-bold">{{ $booking->seller?->name ?? 'Unassigned' }}</p>
        @endcan
      </section>

      <section class="card overflow-hidden">
        <div class="p-5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-display font-semibold text-lg">{{ $pt('title') }}</h2>
            @if ($paidInFull && ! $cancelled)
              <span class="tag tag-lagoon inline-flex items-center gap-1" data-paid-in-full><i data-icon="check" class="w-3.5 h-3.5"></i>{{ $pt('paid_in_full') }}</span>
            @endif
          </div>
          <dl class="mt-4 grid gap-2 text-sm tabular">
            @if ($booking->hasAdminDiscount())
              <div class="flex justify-between gap-3"><dt class="text-muted">{{ $pt('total_before') }}</dt><dd class="font-bold">{{ Format::money($booking->totalBeforeAdminDiscount(), 2) }}</dd></div>
              <div class="flex justify-between gap-3 text-[#12805C]"><dt>{{ $pt('admin_discount') }}{{ $discountLabel }}</dt><dd class="font-bold">− {{ Format::money($booking->admin_discount_amount, 2) }}</dd></div>
              <div class="flex justify-between gap-3"><dt class="text-muted">{{ $pt('net_total') }}</dt><dd class="font-bold" data-net-total>{{ Format::money($booking->grand_total, 2) }}</dd></div>
            @else
              <div class="flex justify-between gap-3"><dt class="text-muted">{{ $pt('total') }}</dt><dd class="font-bold" data-net-total>{{ Format::money($booking->grand_total, 2) }}</dd></div>
            @endif
            <div class="flex justify-between gap-3"><dt class="text-muted">{{ $pt('received') }}</dt><dd class="font-bold">{{ Format::money($booking->amount_paid, 2) }}</dd></div>
            @unless ($cancelled)
              <div class="flex justify-between gap-3 pt-2 border-t border-line"><dt class="font-bold">{{ $pt('still_due') }}</dt><dd class="font-display font-bold text-lg {{ $paidInFull ? 'text-[#12805C]' : 'text-ocean-800' }}" data-still-due>{{ Format::money($due, 2) }}</dd></div>
            @endunless
          </dl>

          {{-- Step 63: the payment plan the guest chose at checkout --}}
          @if ($booking->isDepositPlan())
            @php($depositPct = rtrim(rtrim(number_format((float) $booking->deposit_percentage, 2), '0'), '.'))
            <div class="mt-4 rounded-xl border border-ocean-100 bg-ocean-50 p-3 text-xs tabular" data-deposit-plan>
              <p class="font-bold text-ocean-800">Deposit booking ({{ $depositPct }}%)</p>
              <dl class="mt-2 grid gap-1">
                <div class="flex justify-between gap-3"><dt class="text-muted">Deposit</dt><dd class="font-bold">{{ Format::money($booking->deposit_amount, 2) }}{{ $booking->depositIsPaid() ? ' · paid' : '' }}</dd></div>
                @if ($booking->depositOutstanding() > 0 && ! $cancelled)
                  <div class="flex justify-between gap-3"><dt class="text-muted">Deposit still missing</dt><dd class="font-bold text-sun-600">{{ Format::money($booking->depositOutstanding(), 2) }}</dd></div>
                @endif
                <div class="flex justify-between gap-3"><dt class="text-muted">Balance due by</dt><dd class="font-bold {{ $booking->balanceDatePassed() && $due > 0 ? 'text-[#C42F2F]' : '' }}">{{ Format::date($booking->balance_due_date, 'D j M Y') }}@if ($due > 0 && ! $cancelled && ($left = $booking->daysUntilBalanceDue()) !== null) ({{ $left >= 0 ? $left.' days left' : abs($left).' days overdue' }})@endif</dd></div>
              </dl>
              <p class="mt-2 text-muted">Price fixed once the deposit is paid. The guest gets reminders {{ implode(' and ', (array) config('cruise.deposit.reminder_days')) }} days before this date. <b class="text-ink">If the balance isn't paid in full by this date, the booking is cancelled automatically the next morning and the deposit is kept</b> (the guest and the team are emailed). Record late payments before then; restoring it afterwards keeps it.</p>
            </div>
          @else
            <p class="mt-3 text-xs text-muted" data-full-plan>Full payment plan.</p>
          @endif

          {{-- The admin discount (step 46): what, why, who; admins change or remove it (gate discount-bookings) --}}
          @if ($booking->hasAdminDiscount())
            <div class="mt-4 rounded-xl border border-[#CDEBDC] bg-[#F3FBF7] p-3 text-xs" data-admin-discount>
              <p class="font-bold text-[#12805C]">{{ $pt('admin_discount') }}:
                {{ $percent ? $pt('discount.percent_of', ['value' => trim($discountLabel, ' ()%'), 'base' => Format::money($booking->totalBeforeAdminDiscount(), 2)]).' = ' : '' }}{{ Format::money($booking->admin_discount_amount, 2) }}</p>
              <p class="mt-1 text-ink break-words">{{ $booking->admin_discount_reason }}</p>
              <p class="mt-1 text-muted">{{ $pt('discount.by', [
                  'name' => $booking->adminDiscountedBy ? ($booking->adminDiscountedBy->isSuperAdmin() ? $pt('an_administrator') : $booking->adminDiscountedBy->name) : '—',
                  'date' => Format::date($booking->admin_discounted_at, 'j M Y, H:i'),
              ]) }}</p>
            </div>
          @endif
          @if ($canDiscount)
            <div class="mt-3 flex flex-wrap gap-2">
              <button type="button" class="btn btn-outline btn-sm" data-discount-open><i data-icon="tag" class="w-4 h-4"></i> {{ $booking->hasAdminDiscount() ? $pt('discount.edit') : $pt('discount.add') }}</button>
              @if ($booking->hasAdminDiscount())
                <form method="POST" action="{{ route('admin.bookings.discount.remove', $booking) }}" onsubmit="return confirm(@js($pt('discount.remove_confirm', ['amount' => Format::money($booking->admin_discount_amount, 2), 'base' => Format::money($booking->totalBeforeAdminDiscount(), 2)])))">
                  @csrf @method('DELETE')
                  <button class="btn btn-ghost btn-sm text-[#C42F2F]">{{ $pt('discount.remove') }}</button>
                </form>
              @endif
            </div>
          @endif
          @error('discount_value')<p class="err show mt-2" data-discount-error>{{ $message }}</p>@enderror
        </div>

        @if ($booking->payments->isNotEmpty())
          <ul class="border-t border-line divide-y divide-line text-sm">
            @foreach ($booking->payments as $p)
              @php($refund = $p->type === \App\Enums\PaymentType::Refund)
              <li class="px-5 py-3 flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="font-bold {{ $refund ? 'text-[#C42F2F]' : '' }}">{{ $refund ? 'Refund' : 'Payment' }} · {{ $p->method->label() }}
                    {{-- A late payment an admin accepted after the sailing departed --}}
                    @if ($p->after_departure)<span class="tag tag-sun ms-1" data-after-departure>{{ $pt('after_departure') }}</span>@endif</p>
                  <p class="text-xs text-muted">{{ Format::date($p->received_at, 'j M Y') }}@if ($p->reference) · {{ $p->reference }}@endif {{-- The hidden super admin is not named --}}@if ($p->recordedBy && ! $p->recordedBy->isSuperAdmin()) · by {{ $p->recordedBy->first_name ?: $p->recordedBy->name }}@endif</p>
                  @if ($p->notes)<p class="text-xs text-muted mt-0.5">{{ $p->notes }}</p>@endif
                  {{-- Proof of payment: private files, opened through the panel --}}
                  @if ($p->receipts->isNotEmpty())
                    <ul class="mt-1.5 grid gap-1.5" data-receipts>
                      @foreach ($p->receipts as $r)
                        @php($receiptUrl = route('admin.bookings.payments.receipt', [$booking, $p, $r]))
                        <li class="flex items-center gap-2" data-receipt>
                          @if ($r->isImage())
                            <a href="{{ $receiptUrl }}" target="_blank" rel="noopener" class="shrink-0"><img src="{{ $receiptUrl }}" alt="Receipt {{ $loop->iteration }}" class="w-10 h-10 rounded object-cover border border-line" loading="lazy"></a>
                          @else
                            <a href="{{ $receiptUrl }}" target="_blank" rel="noopener" class="shrink-0 w-10 h-10 rounded border border-line bg-white grid place-items-center text-[10px] font-bold text-[#C42F2F]">PDF</a>
                          @endif
                          <p class="text-xs min-w-0">
                            <a href="{{ $receiptUrl }}" target="_blank" rel="noopener" class="font-bold text-ocean-700 underline break-all">{{ $r->name }}</a>
                            · <a href="{{ $receiptUrl }}?download=1" class="text-muted underline">Download</a>
                          </p>
                        </li>
                      @endforeach
                    </ul>
                  @endif
                </div>
                <div class="text-end shrink-0">
                  <p class="font-bold tabular">{{ $refund ? '−' : '' }}{{ Format::money($p->amount, 2) }}</p>
                  @can('delete-records')
                    <form method="POST" action="{{ route('admin.bookings.payments.destroy', [$booking, $p]) }}" onsubmit="return confirm('Remove this entry?')">
                      @csrf @method('DELETE')
                      <button class="text-xs text-muted hover:text-[#C42F2F] underline">Remove</button>
                    </form>
                  @endcan
                </div>
              </li>
            @endforeach
          </ul>
        @endif

        @if ($departed)
          {{-- Departed: nothing is recorded (BookingPayments::record()), except a late payment an admin accepts --}}
          <div class="border-t border-line p-5 grid gap-3 bg-page/60">
            <p class="rounded-xl border border-sun-600/30 bg-white p-3 text-xs font-semibold text-sun-600" role="note" data-departed-note>{{ $pt($canLatePay ? 'departed_note_admin' : 'departed_note', ['date' => $departedOn]) }}</p>
            @if ($canLatePay)
              <button type="button" class="btn btn-outline btn-sm justify-self-start" data-late-unlock @if ($lateOpen) hidden @endif><i data-icon="clock" class="w-4 h-4"></i> {{ $pt('late_unlock') }}</button>
            @endif
          </div>
        @endif
        @if (! $departed || $canLatePay)
        {{-- Departed: shown only once an admin presses "Accept a late payment", with only a late payment in it --}}
        <form method="POST" action="{{ route('admin.bookings.payments.store', $booking) }}" enctype="multipart/form-data" class="border-t border-line p-5 grid gap-3 bg-page/60" data-payment-form @if ($departed && ! $lateOpen) hidden @endif>
          @csrf
          @if ($departed)<input type="hidden" name="late_payment" value="1">@endif
          <h3 class="font-bold">{{ $departed ? $pt('late_unlock') : ($refundOnly ? $pt('form_title_refund') : $pt('form_title')) }}</h3>
          @if ($refundOnly)
            {{-- Paid in full: "Payment received" is gone (BookingPayments::record() refuses it too) --}}
            <p class="rounded-xl border border-[#CDEBDC] bg-white p-3 text-xs font-semibold text-[#12805C]" role="note" data-paid-in-full-note>{{ $pt('paid_in_full_note') }}</p>
          @endif
          @if ($cancelled && ! $departed)
            {{-- A guest who pays after the automatic cancellation: the payment alone doesn't bring the booking back --}}
            <p class="rounded-xl border border-sun-600/30 bg-white p-3 text-xs font-semibold text-sun-600" role="note" data-restore-reminder>
              This booking is cancelled. If the guest has now paid, record the payment as received, then
              @if ($restore && ! $restore['blocking']) restore the booking with “Restore booking” above. @else ask an admin to restore the booking. @endif
            </p>
          @endif
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="label" for="type">{{ $pt('type') }}</label>
              @php($defaultType = $departed ? 'payment' : old('type', $cancelled || $refundOnly ? 'refund' : 'payment'))
              <select id="type" name="type" class="field !py-2">
                @if ($departed)
                  <option value="payment" selected>{{ $pt('type_late_payment') }}</option>
                @else
                  @unless ($refundOnly)
                    <option value="payment" @selected($defaultType === 'payment')>{{ $pt('type_payment') }}</option>
                  @endunless
                  <option value="refund" @selected($defaultType === 'refund')>{{ $pt('type_refund') }}</option>
                @endif
              </select>
            </div>
            <div>
              <label class="label" for="method">Method</label>
              <select id="method" name="method" class="field !py-2">
                @foreach (\App\Enums\PaymentMethod::cases() as $m)
                  <option value="{{ $m->value }}" @selected(old('method') === $m->value)>{{ $m->label() }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label class="label" for="amount">{{ $pt('amount') }}</label>
              {{-- max: what is still due for a payment, what was received for a refund (switched by the type below;
                   checked again on the locked booking, BookingPayments::record()) --}}
              <input id="amount" name="amount" type="number" step="0.01" min="0.01" class="field !py-2 tabular"
                     max="{{ $defaultType === 'refund' ? $received : $due }}" data-max-payment="{{ $due }}" data-max-refund="{{ $received }}"
                     value="{{ old('amount', $defaultType === 'refund' ? '' : ($due ?: '')) }}">
            </div>
            <div>
              <label class="label" for="received_at">Date</label>
              <input id="received_at" name="received_at" type="date" class="field !py-2" value="{{ old('received_at', today()->toDateString()) }}" max="{{ today()->toDateString() }}">
            </div>
          </div>
          <p class="text-xs font-semibold text-muted -mt-1 tabular" id="amount-limit" data-text-payment="{{ $pt('max_payment', ['amount' => Format::money($due, 2)]) }}" data-text-refund="{{ $pt('max_refund', ['amount' => Format::money($received, 2)]) }}">{{ $defaultType === 'refund' ? $pt('max_refund', ['amount' => Format::money($received, 2)]) : $pt('max_payment', ['amount' => Format::money($due, 2)]) }}</p>
          @error('amount')<p class="err show" data-amount-error>{{ $message }}</p>@enderror
          <div>
            <label class="label" for="reference">Reference</label>
            <input id="reference" name="reference" class="field !py-2" value="{{ old('reference') }}" placeholder="Transfer or receipt number">
          </div>
          <div>
            <label class="label" for="notes">Note</label>
            <input id="notes" name="notes" class="field !py-2" value="{{ old('notes') }}">
          </div>
          <div>
            <label class="label" for="receipts">Payment receipts / proof <span class="font-normal text-muted">(optional, several allowed)</span></label>
            <input id="receipts" name="receipts[]" type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf"
                   data-max-bytes="{{ \App\Models\PaymentReceipt::maxBytes() }}"
                   data-max-total="{{ \App\Support\MediaLibrary::maxPostBytes() }}"
                   data-max-files="{{ \App\Models\PaymentReceipt::MAX_FILES }}"
                   class="field !py-1.5 text-sm file:me-3 file:rounded-full file:border-0 file:bg-ocean-50 file:px-3 file:py-1 file:text-ocean-800 file:font-bold">
            <ul id="receipts-chosen" class="mt-1.5 grid gap-0.5 text-xs text-muted" hidden></ul>
            <p class="text-xs text-muted mt-1">Transfer slips, InstaPay screenshots or PDFs: up to {{ \App\Models\PaymentReceipt::MAX_FILES }} files, JPG, PNG, WebP or PDF, {{ \App\Models\PaymentReceipt::maxLabel() }} each. Hold Ctrl (⌘ on Mac) to pick several. Only staff can open them.</p>
            {{-- The whole form was over PHP's post_max_size (bootstrap/app.php) --}}
            @if (request('receipts') === 'too-large')
              <p class="text-xs text-[#C42F2F] mt-1" data-receipts-too-large>The files were too large to send together (about {{ round(\App\Support\MediaLibrary::maxPostBytes() / 1024 ** 2) }} MB at once). Nothing was recorded: choose fewer or smaller files and try again.</p>
            @endif
            @foreach ($errors->get('receipts*') as $messages)
              @foreach ((array) $messages as $message)<p class="text-xs text-[#C42F2F] mt-1">{{ $message }}</p>@endforeach
            @endforeach
          </div>
          {{-- Step 63: the guest's receipt (what was received, what is left, by when); on by default for deposit bookings --}}
          <label class="flex items-start gap-2 text-sm cursor-pointer" data-notify-guest>
            <input type="checkbox" name="notify_guest" value="1" class="check mt-0.5" @checked(old('notify_guest', $booking->isDepositPlan()))>
            <span>Email the guest a receipt<span class="block text-xs text-muted">{{ $booking->isDepositPlan() ? 'Says the deposit / payment was received, the remaining balance, the due date ('.Format::date($booking->balance_due_date).') and that the booking is cancelled and the deposit kept if it isn\'t paid by then.' : 'Says the payment was received and what is still due.' }} Payments only, not refunds.</span></span>
          </label>
          <button class="btn btn-primary btn-sm" data-record-payment>{{ $pt('record') }}</button>
        </form>
        @endif
      </section>

      {{-- Step 63: each time the guest went to EasyKash to pay (pending: not paid, or not confirmed yet) --}}
      @if ($booking->onlinePayments->isNotEmpty())
        <section class="card p-5 text-sm" id="online-payments">
          <h2 class="font-bold">Online payments (EasyKash)</h2>
          <ul class="mt-2 divide-y divide-line">
            @foreach ($booking->onlinePayments as $op)
              <li class="py-2 flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="font-semibold">{{ ucfirst($op->purpose) }} · {{ Format::money($op->amount, 2) }} <span class="text-muted font-normal">({{ $op->charge_currency }} {{ number_format((float) $op->charge_amount, 2) }})</span></p>
                  <p class="text-xs text-muted">Ref. {{ $op->customer_reference ?? '—' }}{{ $op->provider_reference ? ' · EasyKash '.$op->provider_reference : '' }}{{ $op->provider_method ? ' · '.$op->provider_method : '' }} · {{ Format::date($op->created_at, 'j M Y, H:i') }}</p>
                </div>
                <span class="tag {{ $op->isPaid() ? 'tag-lagoon' : ($op->isPending() ? 'tag-ocean' : 'tag-sun') }} shrink-0">{{ ucfirst($op->status) }}</span>
              </li>
            @endforeach
          </ul>
        </section>
      @endif

      <section class="card p-5 text-sm">
        <h2 class="font-bold">Cancellation policy today</h2>
        <p class="text-muted mt-1">{{ $policy['days'] >= 0 ? $policy['days'].' days before departure' : 'Already departed' }}: <b class="text-ink">{{ $policy['when'] }}</b> → <b class="text-ink">{{ $policy['penalty'] }}</b>{{ $booking->isDepositPlan() ? ' (deposit booking policy)' : '' }}.</p>
      </section>
    </aside>
  </div>

  {{-- Admin discount dialog (step 46): type, value, reason, with a live preview of the new net total and what is
       still due. The server works it out again on the locked booking (BookingPayments::applyDiscount()). --}}
  @if ($canDiscount)
    @php($base = $booking->totalBeforeAdminDiscount())
    @php($discountOpen = $errors->hasAny(['discount_type', 'discount_value', 'discount_reason']))
    <dialog id="discount-dialog" class="w-[min(92vw,460px)] rounded-2xl p-0 shadow-xl backdrop:bg-ink/40" aria-labelledby="discount-title" @if ($discountOpen) data-open-on-load @endif>
      <form method="POST" action="{{ route('admin.bookings.discount.apply', $booking) }}" class="p-5 sm:p-6 grid gap-4 text-sm"
            data-base="{{ $base }}" data-received="{{ round((float) $booking->amount_paid, 2) }}">
        @csrf @method('PUT')
        <div class="flex items-start justify-between gap-3">
          <h2 id="discount-title" class="font-display font-semibold text-lg">{{ $pt('discount.dialog_title') }}</h2>
          <button type="button" class="text-muted hover:text-ink" data-discount-close aria-label="{{ $pt('discount.cancel') }}"><i data-icon="x" class="w-5 h-5"></i></button>
        </div>
        <p class="text-muted -mt-2">{{ $pt('discount.dialog_intro', ['base' => Format::money($base, 2)]) }}</p>

        <fieldset>
          <legend class="label">{{ $pt('discount.type') }}</legend>
          @php($oldType = old('discount_type', $booking->admin_discount_type?->value ?? 'fixed'))
          <div class="grid grid-cols-2 gap-2">
            @foreach (['fixed', 'percentage'] as $type)
              <label class="flex items-center gap-2 rounded-xl border border-line px-3 py-2 cursor-pointer has-[:checked]:border-ocean-600 has-[:checked]:bg-ocean-50">
                <input type="radio" name="discount_type" value="{{ $type }}" @checked($oldType === $type)> <span class="font-semibold">{{ $pt("discount.$type") }}</span>
              </label>
            @endforeach
          </div>
          @error('discount_type')<p class="err show">{{ $message }}</p>@enderror
        </fieldset>

        <div>
          <label class="label" for="discount_value">{{ $pt('discount.value') }}</label>
          <input id="discount_value" name="discount_value" type="number" step="0.01" min="0.01" required class="field !py-2 tabular"
                 value="{{ old('discount_value', $booking->hasAdminDiscount() ? rtrim(rtrim(number_format((float) $booking->admin_discount_value, 2, '.', ''), '0'), '.') : '') }}">
          @error('discount_value')<p class="err show">{{ $message }}</p>@enderror
        </div>

        <div>
          <label class="label" for="discount_reason">{{ $pt('discount.reason') }}</label>
          <textarea id="discount_reason" name="discount_reason" rows="2" maxlength="500" required class="field" placeholder="{{ $pt('discount.reason_placeholder') }}">{{ old('discount_reason', $booking->admin_discount_reason) }}</textarea>
          @error('discount_reason')<p class="err show">{{ $message }}</p>@enderror
        </div>

        <div class="rounded-xl border border-line bg-page/60 p-3 tabular" data-discount-preview aria-live="polite">
          <p class="text-xs font-bold text-muted mb-2">{{ $pt('discount.preview') }}</p>
          <dl class="grid gap-1.5">
            <div class="flex justify-between gap-3"><dt class="text-muted">{{ $pt('total_before') }}</dt><dd class="font-bold">{{ Format::money($base, 2) }}</dd></div>
            <div class="flex justify-between gap-3 text-[#12805C]"><dt>{{ $pt('discount.preview_discount') }}</dt><dd class="font-bold" data-preview-discount>—</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">{{ $pt('discount.preview_net') }}</dt><dd class="font-bold" data-preview-net>—</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">{{ $pt('received') }}</dt><dd class="font-bold">{{ Format::money($booking->amount_paid, 2) }}</dd></div>
            <div class="flex justify-between gap-3 pt-1.5 border-t border-line"><dt class="font-bold">{{ $pt('discount.preview_due') }}</dt><dd class="font-display font-bold text-base text-ocean-800" data-preview-due>—</dd></div>
          </dl>
          <p class="mt-2 text-xs font-semibold text-[#C42F2F]" data-preview-error hidden></p>
          @if ((float) $booking->amount_paid > 0)
            <p class="mt-2 text-xs text-muted">{{ $pt('discount.received_note', ['amount' => Format::money($booking->amount_paid, 2)]) }}</p>
          @endif
        </div>

        <div class="flex flex-wrap justify-end gap-2">
          <button type="button" class="btn btn-ghost btn-sm" data-discount-close>{{ $pt('discount.cancel') }}</button>
          <button class="btn btn-primary btn-sm" data-discount-save>{{ $pt('discount.save') }}</button>
        </div>
      </form>
    </dialog>
  @endif

  {{-- Restore at a changed price: old price, today's price and the difference, then approve (submits the restore form
       with confirm_price_change) or cancel (the booking stays cancelled). Opens again by itself when the server sent
       the admin back to approve (BookingController::restore()). --}}
  @if ($restorePriceChanged)
    @php($p = $restorePrice)
    <dialog id="restore-price-dialog" class="w-[min(92vw,480px)] rounded-2xl p-0 shadow-xl backdrop:bg-ink/40" aria-labelledby="restore-price-title" @if (session('restore_price_review')) data-open-on-load @endif>
      <div class="p-5 sm:p-6 grid gap-4 text-sm">
        <div class="flex items-start justify-between gap-3">
          <h2 id="restore-price-title" class="font-display font-semibold text-lg">The price has changed</h2>
          <button type="button" class="text-muted hover:text-ink" data-restore-price-close aria-label="Cancel"><i data-icon="x" class="w-5 h-5"></i></button>
        </div>
        <p class="text-muted -mt-2">Booking {{ $booking->reference }} costs {{ $p['diff'] > 0 ? 'more' : 'less' }} today than when it was booked: the same sailing, cabins and guests at today's cabin prices and port taxes, keeping its agent rate, offers and promo code.</p>

        <div class="rounded-xl border border-line bg-page/60 p-3 tabular">
          <dl class="grid gap-1.5">
            <div class="flex justify-between gap-3"><dt class="text-muted">Old price (when booked)</dt><dd class="font-bold" data-restore-price-old>{{ Format::money($p['old'], 2) }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">Today's price</dt><dd class="font-bold" data-restore-price-new>{{ Format::money($p['new'], 2) }}</dd></div>
            <div class="flex justify-between gap-3 {{ $p['diff'] > 0 ? 'text-[#C42F2F]' : 'text-[#12805C]' }}"><dt class="font-bold">Difference</dt><dd class="font-display font-bold text-base" data-restore-price-diff>{{ $signedMoney($p['diff']) }}</dd></div>
            @if ($p['adminDiscount'] > 0)
              <div class="flex justify-between gap-3 pt-1.5 border-t border-line text-[#12805C]"><dt>Admin discount (kept)</dt><dd class="font-bold">− {{ Format::money($p['adminDiscount'], 2) }}</dd></div>
              <div class="flex justify-between gap-3"><dt class="text-muted">New net total</dt><dd class="font-bold">{{ Format::money($p['grandTotal'], 2) }}</dd></div>
            @endif
            <div class="flex justify-between gap-3 pt-1.5 border-t border-line"><dt class="text-muted">Received</dt><dd class="font-bold">{{ Format::money($p['paid'], 2) }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="font-bold">Still due at the new price</dt><dd class="font-display font-bold text-base text-ocean-800" data-restore-price-due>{{ Format::money($p['due'], 2) }}</dd></div>
          </dl>
          @if ($p['overpaid'] > 0)
            <p class="mt-2 text-xs font-semibold text-[#C42F2F]">The guest has paid {{ Format::money($p['overpaid'], 2) }} more than the new total: record a refund after restoring.</p>
          @endif
          @if ($booking->inDisplayCurrency())
            <p class="mt-2 text-xs text-muted">The guest sees {{ $booking->money($p['grandTotal']) }} instead of {{ $booking->money($p['oldGrandTotal']) }}, at the booking day's rate.</p>
          @endif
        </div>

        <p class="text-xs text-muted">Approving saves the new price on the booking (its total and what is left to pay), restores it and writes the change in the team notes. Cancel leaves the booking cancelled.</p>
        <div class="flex flex-wrap justify-end gap-2">
          <button type="button" class="btn btn-ghost btn-sm" data-restore-price-close>Cancel</button>
          <button form="restore-form" name="confirm_price_change" value="1" class="btn btn-primary btn-sm" data-restore-price-approve>Approve &amp; restore with new price</button>
        </div>
      </div>
    </dialog>
  @endif

  @push('scripts')
    <script>
      // Payment form: the amount's limit follows the type (payment: still due; refund: received)
      (function () {
        var type = document.getElementById('type'), amount = document.getElementById('amount'), hint = document.getElementById('amount-limit');
        if (!type || !amount) return;
        type.addEventListener('change', function () {
          var refund = this.value === 'refund';
          amount.max = refund ? amount.dataset.maxRefund : amount.dataset.maxPayment;
          if (hint) hint.textContent = refund ? hint.dataset.textRefund : hint.dataset.textPayment;
          if (!refund && !amount.value && +amount.dataset.maxPayment > 0) amount.value = amount.dataset.maxPayment;
        });
      })();

      // Departed sailing, admins: "Accept a late payment" shows the late payment form
      (function () {
        var btn = document.querySelector('[data-late-unlock]');
        if (!btn) return;
        btn.addEventListener('click', function () {
          document.querySelector('[data-payment-form]').hidden = false;
          btn.hidden = true;
          document.getElementById('amount').focus();
        });
      })();

      // Admin discount dialog (step 46): open / close, and the live preview (same sums as BookingPayments)
      (function () {
        var dialog = document.getElementById('discount-dialog');
        if (!dialog) return;
        var form = dialog.querySelector('form'), base = +form.dataset.base, received = +form.dataset.received;
        var value = form.querySelector('#discount_value'), out = function (k) { return form.querySelector('[data-preview-' + k + ']'); };
        var T = @json($discountWords);
        var cents = function (n) { return Math.round(n * 100) / 100; };
        var money = function (n) { return '$' + cents(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        var update = function () {
          var percent = (form.querySelector('[name=discount_type]:checked') || {}).value === 'percentage';
          var v = parseFloat(value.value);
          value.max = percent ? 100 : '';
          var amount = isNaN(v) ? 0 : cents(percent ? base * v / 100 : v), net = cents(base - amount), error = '';
          if (!isNaN(v) && v <= 0) error = T.positive;
          else if (percent && v > 100) error = T.percent;
          else if (amount >= base) error = T.whole.replace('__TOTAL__', money(base));
          else if (net < received) error = T.below.replace('__NET__', money(net)).replace('__RECEIVED__', money(received)).replace('__MAX__', money(base - received));
          out('discount').textContent = amount > 0 ? '− ' + money(amount) : '—';
          out('net').textContent = amount > 0 && !error ? money(net) : '—';
          var due = cents(net - received);
          out('due').textContent = amount > 0 && !error ? (due <= 0 ? T.paid + ' · ' + money(0) : money(due)) : '—';
          out('error').textContent = error; out('error').hidden = !error;
          form.querySelector('[data-discount-save]').disabled = !!error || !(amount > 0);
        };
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        document.querySelectorAll('[data-discount-open]').forEach(function (b) { b.addEventListener('click', function () { update(); dialog.showModal(); value.focus(); }); });
        dialog.querySelectorAll('[data-discount-close]').forEach(function (b) { b.addEventListener('click', function () { dialog.close(); }); });
        update();
        if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
      })();

      @if ($restorePriceChanged)
      // Restore at a changed price: the restore button opens the price dialog (the availability override checked
      // first, when shown); approving submits the restore form with confirm_price_change, cancelling closes it
      (function () {
        var dialog = document.getElementById('restore-price-dialog'), form = document.getElementById('restore-form');
        if (!dialog || !form) return;
        document.querySelectorAll('[data-restore-price-open]').forEach(function (b) {
          b.addEventListener('click', function () { if (form.reportValidity()) dialog.showModal(); });
        });
        dialog.querySelectorAll('[data-restore-price-close]').forEach(function (b) { b.addEventListener('click', function () { dialog.close(); }); });
        dialog.querySelector('[data-restore-price-approve]').addEventListener('click', function (e) {
          if (!form.checkValidity()) { e.preventDefault(); dialog.close(); form.reportValidity(); }
        });
        if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
      })();
      @endif

      // Receipts: list the chosen files, and refuse too many / too large before uploading (the server checks again)
      (function () {
        var input = document.getElementById('receipts'), list = document.getElementById('receipts-chosen');
        if (!input) return;
        var mb = function (b) { return (b / 1048576).toFixed(1).replace(/\.0$/, '') + ' MB'; };
        input.addEventListener('change', function () {
          var files = Array.prototype.slice.call(this.files), d = this.dataset, problem = null;
          var total = files.reduce(function (s, f) { return s + f.size; }, 0);
          var big = files.filter(function (f) { return f.size > +d.maxBytes; });
          if (files.length > +d.maxFiles) problem = 'Choose at most ' + d.maxFiles + ' files at a time.';
          else if (big.length) problem = big.map(function (f) { return f.name + ' is ' + mb(f.size); }).join(', ') + '; the limit is ' + mb(+d.maxBytes) + ' per file.';
          // Leave room for the rest of the form
          else if (total > +d.maxTotal - 65536) problem = 'Together these files are ' + mb(total) + '; the server accepts about ' + mb(+d.maxTotal) + ' at once. Choose fewer or smaller files.';
          if (problem) { alert(problem); this.value = ''; files = []; }

          list.textContent = '';
          files.forEach(function (f) {
            var li = document.createElement('li');
            li.textContent = '📎 ' + f.name + ' (' + mb(f.size) + ')';
            list.appendChild(li);
          });
          list.hidden = !files.length;
        });
      })();
    </script>
  @endpush
@endsection
