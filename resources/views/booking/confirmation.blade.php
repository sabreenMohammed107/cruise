{{-- Guest voucher (step 36): Menatours / Safer banners (public/images/voucher), total in the booked currency only,
     travellers table, day-by-day itinerary; prints on A4 (theme.css "Print").
     Converted from legacy-html/confirmation.html. Rendered on the server from the saved booking
     (the template filled #ref, #trip and #people from sessionStorage). Words: lang/{en,ar}/site.php → confirmation, booking. --}}
@extends('layouts.app')
@use('App\Support\Bi')
@use('App\Support\VoucherText')

@section('title', __('site.confirmation.title'))
@section('robots', 'noindex,follow')

@php
  $sailing = $booking->sailing;
  $cruise = $sailing->cruise;
  // In the currency the guest booked in, at that day's rate (bookings.display_currency / exchange_rate)
  $money = fn ($n) => $booking->money($n);
  // Dates with month names in the page language (Carbon follows the app locale), Western digits as on the rest of the site
  $date = fn ($d) => $d->translatedFormat('j M Y');
  $guestText = collect(['adult' => $booking->adults, 'child' => $booking->children, 'infant' => $booking->infants])
      ->filter()
      ->map(fn ($n, $band) => trans_choice("site.guests.$band", $n, ['count' => $n]))
      ->join(__('site.guests.join'));
  $bandLabels = \App\Models\AgeBand::all()->mapWithKeys(fn ($b) => [$b->key->value => $b->tr('label')]);
  $cabin = $booking->cabinCategory;
  $several = $booking->cabins->count() > 1;
  // The cruise's photo from this site, or null without one (App\Support\VoucherImage)
  $cruiseImage = \App\Support\VoucherImage::url($cruise);
  // [heading or null, travellers] per cabin: "Cabin 2 · Balcony Cabin (2 adults)"
  $groups = $several
      ? $booking->cabins->map(fn ($c) => [
          __('ui.details.cabin_n', ['n' => $c->position]).' · '.$c->name().' ('.collect($c->guestCounts())->filter()->map(fn ($n, $band) => trans_choice("site.guests.$band", $n, ['count' => $n]))->join(__('site.guests.join')).')',
          $c->travellers,
      ])->all()
      : [[null, $booking->travellers]];
  $cancelled = $booking->status === \App\Enums\BookingStatus::Cancelled;
  // As the admin (Booking::stage()): "Pending payment" while nothing is paid, part paid (pending, waiting for the
  // rest) while something is still due, "Confirmed" only once paid in full
  $stage = $booking->stage();
  $paid = $stage === 'confirmed';
  $partPaid = $stage === 'part_paid';
  // Step 63: the payment plan, what is due now and by when (App\Services\DepositPlan, OnlinePayments)
  $isDeposit = $booking->isDepositPlan();
  $pct = rtrim(rtrim(number_format((float) $booking->deposit_percentage, 2), '0'), '.');
  $balanceDays = (int) config('cruise.deposit.balance_days');
  $payable = $booking->amountPayableNow();
  $purpose = $booking->paymentPurposeNow();
  $overdue = $booking->payment_status === \App\Enums\PaymentStatus::Overdue;
  // The staff member the booking is assigned to (bookings.seller_id, Admin → Bookings), while they are still staff:
  // named under the payment summary with their number (tel: link, digits only), none when unassigned
  $staff = $booking->seller?->isStaff() ? $booking->seller : null;
  $staffPhone = $staff?->full_phone;
  $staffDial = ltrim(preg_replace('/\D+/', '', (string) $staff?->phone_dial), '0');
  $staffDigits = preg_replace('/\D+/', '', (string) $staff?->phone);
  // "+20 01001234567" → "+201001234567"; without a dialling code, the number as given
  $staffTel = $staffPhone ? ($staffDial !== '' ? '+'.$staffDial.ltrim($staffDigits, '0') : $staffDigits) : null;
  $resultTone = match ($paymentResult) {
      'paid' => 'bg-[#E3F5EE] text-[#0E6B4C]',
      'pending' => 'bg-ocean-50 text-ocean-700',
      default => 'bg-sun-50 text-sun-600',
  };
@endphp

@section('content')
  <!-- Shown after the guest confirms, and after paying on EasyKash (step 63). Without online payment the team arranges it offline. -->
  <main class="flex-1 max-w-3xl w-full mx-auto px-4 sm:px-6 py-10 sm:py-14">
    <div id="success">
      {{-- Step 63: back from EasyKash, or "Pay now" could not start (BookingController::pay() / paymentReturn()) --}}
      @if ($paymentResult && \Illuminate\Support\Facades\Lang::has('site.payment.result_'.$paymentResult))
        <p class="no-print mb-8 flex gap-2 items-start rounded-2xl px-4 py-3 font-semibold {{ $resultTone }}" role="status" data-payment-result="{{ $paymentResult }}">
          <i data-icon="{{ $paymentResult === 'paid' ? 'check' : ($paymentResult === 'pending' ? 'clock' : 'alert') }}" class="w-5 h-5 mt-0.5 shrink-0"></i>
          <span>{{ __('site.payment.result_'.$paymentResult) }}</span>
        </p>
      @endif
      <div class="text-center no-print">
        <span class="inline-grid place-items-center w-16 h-16 rounded-full bg-[#E3F5EE] text-[#12805C]"><i data-icon="check" class="w-8 h-8"></i></span>
        <h1 class="font-display font-bold text-3xl sm:text-4xl mt-5">{{ $cancelled ? __('site.confirmation.cancelled_title') : __('site.confirmation.booked') }}</h1>
        @unless ($cancelled)
          {{-- Email and phone are LTR islands (dir="ltr") kept whole (inline-block), so in Arabic the "+" stays
               with the digits and the number never breaks across lines. text-ink is the theme's dark text colour. --}}
          <p class="text-muted mt-3 max-w-xl mx-auto leading-relaxed">{!! __('site.confirmation.sent', [
              'email' => '<span dir="ltr" class="inline-block max-w-full break-all font-semibold text-ink">'.e($booking->contact_email).'</span>',
              'phone' => '<span dir="ltr" class="inline-block font-semibold text-ink">'.e(trim($booking->contact_dial).preg_replace('/\s+/', '', (string) $booking->contact_phone)).'</span>',
              'hours' => (int) config('cruise.payment_contact_hours'),
          ]) !!}</p>
        @endunless
      </div>

      <!-- Voucher: also what prints (A4, theme.css "Print"), between the Menatours / Safer header and footer banners -->
      <article class="card pass overflow-hidden mt-10" style="--perf-bg:#F5F8FB" id="voucher">
        {{-- Print frame: the banners are this table's header and footer rows, which browsers repeat at the top and
             bottom of every printed page (theme.css "Print"). On screen it is plain blocks: header banner, voucher,
             footer banner. tfoot comes after tbody so the screen order is right. --}}
        <table class="voucher-frame">
          <thead><tr><td><img src="{{ asset('images/voucher/voucher-footer.jpg') }}" alt="Menatours · Safer" class="voucher-banner voucher-banner-top" width="1600" height="255"></td></tr></thead>
          <tbody><tr><td>
        <div class="voucher-bar bg-ocean-700 text-white p-6 sm:p-7 flex flex-wrap items-center justify-between gap-4">
          <div>
            <p class="text-xs text-ocean-200 font-semibold">{{ __('site.confirmation.reference') }}</p>
            <p class="font-display font-bold text-3xl tabular tracking-wide" dir="ltr">{{ $booking->reference }}</p>
          </div>
          <div class="text-end">
            @if ($cancelled)
              <span class="inline-flex items-center gap-1.5 rounded-full bg-sun-50 text-sun-600 px-3 py-1 text-sm font-bold">{{ __('site.confirmation.cancelled') }}</span>
            @elseif ($overdue)
              <span class="inline-flex items-center gap-1.5 rounded-full bg-sun-50 text-sun-600 px-3 py-1 text-sm font-bold"><i data-icon="alert" class="w-4 h-4"></i> {{ __('site.confirmation.balance_overdue') }}</span>
            @elseif ($partPaid && $booking->depositIsPaid())
              {{-- Step 63: the deposit is paid, the balance due later; pending until it is paid in full --}}
              <span class="inline-flex items-center gap-1.5 rounded-full bg-ocean-50 text-ocean-700 px-3 py-1 text-sm font-bold" data-deposit-paid><i data-icon="clock" class="w-4 h-4"></i> {{ __('site.confirmation.deposit_paid') }}</span>
            @elseif ($partPaid)
              <span class="inline-flex items-center gap-1.5 rounded-full bg-ocean-50 text-ocean-700 px-3 py-1 text-sm font-bold" data-part-paid><i data-icon="clock" class="w-4 h-4"></i> {{ __('site.confirmation.part_paid') }}</span>
            @elseif ($paid)
              <span class="inline-flex items-center gap-1.5 rounded-full bg-[#E3F5EE] text-[#0E6B4C] px-3 py-1 text-sm font-bold"><i data-icon="check" class="w-4 h-4"></i> {{ __('site.confirmation.confirmed') }}</span>
            @else
              <span class="inline-flex items-center gap-1.5 rounded-full bg-sun-50 text-sun-600 px-3 py-1 text-sm font-bold"><i data-icon="clock" class="w-4 h-4"></i> {{ __('site.confirmation.pending') }}</span>
            @endif
            {{-- Only the currency the guest booked in (EGP or USD); no USD equivalent or rate (step 36) --}}
            <p class="text-sm text-ocean-100 mt-2">{{ __('site.confirmation.total') }} <b class="text-white tabular" dir="ltr">{{ $money($booking->grand_total) }}</b></p>
          </div>
        </div>
        {{-- Held without payment: cancelled automatically at hold_until (App\Services\UnpaidBookings) --}}
        @if (! $cancelled && ($hold = $booking->holdForDisplay()))
          <div class="voucher-hold-wrap px-6 sm:px-7 pt-6 sm:pt-7">
            <p class="flex gap-2 items-start rounded-xl bg-sun-50 text-sun-600 px-4 py-3 text-sm font-semibold">
              <i data-icon="clock" class="w-4 h-4 mt-0.5 shrink-0"></i>
              {{-- Held again after staff restored it (step 57): says so --}}
              <span>{{ __($hold['restored'] ? 'site.confirmation.hold_restored' : 'site.confirmation.hold', ['hours' => $hold['hours'], 'date' => $date($hold['until']), 'time' => $hold['until']->format('H:i')]) }}</span>
            </p>
          </div>
        @endif
        {{-- Step 63: payment summary (total / deposit / paid / remaining / balance due by) and "Pay now" (EasyKash) --}}
        @unless ($cancelled)
          <div class="px-6 sm:px-7 pt-6 sm:pt-7" id="payment-summary">
            <div class="rounded-2xl border border-line p-4 sm:p-5">
              <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h3 class="font-bold">{{ __('site.payment.summary_title') }}</h3>
                {{-- The deposit plan, or where the payment stands: never "full payment" while something is still due --}}
                <span class="text-xs font-semibold {{ $partPaid ? 'text-ocean-700' : 'text-muted' }}" data-payment-state>{{ $isDeposit
                    ? __('site.payment.plan_deposit', ['percent' => $pct])
                    : __('site.payment.'.match ($stage) { 'confirmed' => 'state_paid', 'part_paid' => 'state_part_paid', default => 'state_unpaid' }) }}</span>
              </div>
              {{-- A plain table, not flex / grid (theme.css "voucher-summary"): one row per line, the label on the
                   start side (right in Arabic), the amount on the end side and never split from its currency, the
                   same on screen, in print and in the PDF sheets --}}
              <table class="voucher-summary mt-3 text-sm tabular" dir="{{ Bi::isArabic() ? 'rtl' : 'ltr' }}">
                <colgroup><col class="voucher-summary-label"><col class="voucher-summary-value"></colgroup>
                <tbody>
                  <tr><th scope="row" class="text-muted">{{ __('site.payment.total') }}</th><td class="font-bold"><bdi dir="ltr">{{ $money($booking->grand_total) }}</bdi></td></tr>
                  @if ($isDeposit)
                    <tr data-deposit-amount><th scope="row" class="text-muted">{{ __('site.payment.deposit', ['percent' => $pct]) }}</th><td class="font-bold"><bdi dir="ltr">{{ $booking->chargeLabel((float) $booking->deposit_amount) }}</bdi></td></tr>
                  @endif
                  <tr><th scope="row" class="text-muted">{{ __('site.payment.paid') }}</th><td class="font-bold"><bdi dir="ltr">{{ $booking->chargeLabel((float) $booking->amount_paid) }}</bdi></td></tr>
                  <tr class="voucher-summary-total" data-remaining><th scope="row" class="font-bold">{{ __('site.payment.remaining') }}</th><td class="font-display font-bold text-lg {{ $booking->amountDue() > 0 ? 'text-ocean-800' : 'text-[#12805C]' }}"><bdi dir="ltr">{{ $booking->dueLabel() }}</bdi></td></tr>
                  @if ($isDeposit && $booking->balance_due_date && $booking->amountDue() > 0)
                    <tr class="voucher-summary-note" data-balance-due><th scope="row" class="text-muted">{{ __('site.payment.due_by') }}</th><td class="font-bold">{{ __('site.payment.due_by_value', ['date' => $date($booking->balance_due_date), 'days' => $balanceDays]) }}</td></tr>
                  @endif
                </tbody>
              </table>
              @if ($booking->amountDue() <= 0)
                <p class="mt-3 flex gap-2 items-center text-sm font-semibold text-[#12805C]"><i data-icon="check" class="w-4 h-4 shrink-0"></i>{{ __('site.payment.paid_in_full') }}</p>
              @elseif ($overdue)
                <p class="mt-3 flex gap-2 items-start rounded-xl bg-sun-50 text-sun-600 px-3 py-2 text-sm font-semibold"><i data-icon="alert" class="w-4 h-4 mt-0.5 shrink-0"></i><span>{{ __('site.payment.overdue', ['date' => $date($booking->balance_due_date)]) }}</span></p>
              @elseif ($isDeposit)
                @if ($booking->depositIsPaid())
                  <p class="mt-3 flex gap-2 items-start text-xs font-semibold text-lagoon-600"><i data-icon="check" class="w-4 h-4 shrink-0"></i><span>{{ __('site.payment.price_locked') }}</span></p>
                @endif
                <p class="mt-2 flex gap-2 items-start text-xs font-semibold text-sun-600" data-deposit-warning><i data-icon="alert" class="w-4 h-4 shrink-0"></i><span>{{ __('site.payment.deposit_warning', ['days' => $balanceDays]) }}</span></p>
              @endif
              @if ($payable > 0)
                <div class="no-print mt-4">
                  @if ($onlinePayment)
                    <form method="POST" action="{{ route('booking.pay', $booking) }}">
                      @csrf
                      <button class="btn btn-accent w-full sm:w-auto" id="pay-now"><i data-icon="check" class="w-5 h-5"></i> {{ __('site.payment.pay_'.$purpose, ['amount' => $booking->payableLabel()]) }}</button>
                    </form>
                    <p class="text-xs text-muted mt-2">{{ __('site.payment.secure') }}</p>
                  @else
                    <p class="text-sm text-muted">{{ __('site.payment.offline') }}</p>
                  @endif
                </div>
              @endif
              {{-- The staff member following up this booking (Admin → Bookings → Assigned seller): name and number,
                   on screen, in print and in the PDF; nothing at all while it is unassigned. A table like the summary
                   (theme.css "voucher-staff"), so the PDF sheets lay it out as the screen does. --}}
              @if ($staff)
                <div class="voucher-staff mt-4 rounded-xl bg-ocean-50 px-4 py-3" data-staff>
                  <table class="voucher-staff-table text-sm" dir="{{ Bi::isArabic() ? 'rtl' : 'ltr' }}">
                    <colgroup><col class="voucher-staff-label"><col></colgroup>
                    <tbody>
                      <tr>
                        <th scope="row" class="text-muted"><i data-icon="user" class="w-4 h-4"></i>{{ __('site.payment.staff') }}</th>
                        <td class="font-bold" data-staff-name>{{ $staff->name }}</td>
                      </tr>
                      @if ($staffPhone)
                        <tr>
                          <th scope="row" class="text-muted"><i data-icon="phone" class="w-4 h-4"></i>{{ __('site.payment.staff_phone') }}</th>
                          <td class="font-bold"><a href="tel:{{ $staffTel }}" class="text-ocean-700 tabular" dir="ltr" data-staff-phone>{{ $staffPhone }}</a></td>
                        </tr>
                      @endif
                    </tbody>
                  </table>
                </div>
              @endif
            </div>
          </div>
        @endunless
        <div class="p-6 sm:p-7" id="voucher-trip">
          {{-- The cruise's photo, from this site (App\Support\VoucherImage), turned into a data: URI before the PDF is
               drawn; none without a photo, and gone (page and PDF) if it can't be read --}}
          @if ($cruiseImage)
            <img src="{{ $cruiseImage }}" alt="{{ VoucherText::clean($cruise->tr('name')) }}" class="voucher-cruise-image" width="1200" height="450" data-cruise-image onerror="this.remove()">
          @endif
          <h2 class="font-display font-semibold text-xl">{{ VoucherText::clean($cruise->tr('name')) }}</h2>
          {{-- In reading order (right to left in Arabic): departure, return, ship / duration, cabin, guests. A date on
               its own line ("22 ديسمبر 2026"), the port under it. A plain table of three equal columns (theme.css
               "voucher-facts"), not a grid, so the PDF sheets and print lay it out exactly as the screen does. --}}
          @php
            $facts = [

                __('site.booking.departs') => [$date($sailing->departure_date), Bi::port($cruise->departure_port)],
                __('site.booking.returns') => [$date($sailing->return_date), Bi::port($cruise->arrival_port)],
                __('site.booking.ship') => [$cruise->ship->tr('name'), null],
                __('site.booking.duration') => [trans_choice('site.nights', $cruise->nights, ['count' => $cruise->nights]), null],
                // one cabin: its name; several (step 15): how many, each listed below
                ($several ? __('site.booking.cabins') : __('site.booking.cabin')) => [$several
                    ? trans_choice('ui.details.cabins_count', $booking->cabins->count(), ['count' => $booking->cabins->count()])
                    : (app()->getLocale() === 'ar' ? ($cabin->name_ar ?: $cabin->name_en) : $cabin->name_en), null],
                __('site.booking.guests') => [$guestText, null],
            ];
          @endphp
          <table class="voucher-facts mt-5" dir="{{ Bi::isArabic() ? 'rtl' : 'ltr' }}">
            <colgroup><col><col><col></colgroup>
            <tbody>
              @foreach (array_chunk($facts, 3, true) as $row)
                <tr>
                  @foreach ($row as $label => [$value, $sub])
                    <td>
                      <span class="voucher-facts-label text-xs font-semibold text-muted">{{ $label }}</span>
                      <span class="voucher-facts-value font-bold">{{ VoucherText::clean($value) }}</span>
                      @if (filled($sub))<span class="voucher-facts-sub text-sm font-semibold text-muted">{{ $sub }}</span>@endif
                    </td>
                  @endforeach
                  @for ($i = count($row); $i < 3; $i++)<td></td>@endfor
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        {{-- What the fare includes and doesn't: the cruise page's lists (Admin → Cruise pages → Cruise details) --}}
        @if ($fare->isNotEmpty())
          <div class="perf-x"></div>
          <div class="p-6 sm:p-7 voucher-fare grid sm:grid-cols-2 gap-6">
            @foreach ($fare as $key => $section)
              <div>
                <h3 class="font-bold mb-3">{{ $section->bi('title') }}</h3>
                <ul class="grid gap-2 text-sm {{ $key === 'not_included' ? 'text-muted' : '' }}">
                  @foreach ($section->items as $item)
                    <li class="flex gap-2"><i data-icon="{{ $item->icon ?: ($key === 'included' ? 'check' : 'minus') }}" class="w-4 h-4 mt-0.5 shrink-0 {{ $key === 'included' ? 'text-lagoon-600' : '' }}"></i><span>{{ $item->bi('title') }}</span></li>
                  @endforeach
                </ul>
              </div>
            @endforeach
          </div>
        @endif
        {{-- The packages of this sailing (Admin → Cruises → Packages): "You can also enjoy the …", not in the price --}}
        @if (! $cancelled && $packages->isNotEmpty())
          <div class="perf-x"></div>
          <div class="p-6 sm:p-7 voucher-packages" id="voucher-packages">
            <div class="grid gap-4">
              @foreach ($packages as $package)
                <section class="rounded-2xl border border-line p-4 sm:p-5" data-package="{{ $package->id }}">
                  <h3 class="font-display font-semibold text-lg">{{ __('site.confirmation.package_offer', ['name' => $package->tr('name')]) }}</h3>
                  @if ($package->filledBi('description'))<p class="text-sm text-muted mt-1 leading-relaxed">{{ $package->bi('description') }}</p>@endif
                  <p class="text-xs font-semibold text-muted mt-3 mb-2">{{ __('site.confirmation.package_includes') }}</p>
                  <ul class="grid gap-2 text-sm">
                    @foreach ($package->itemsText() as $item)
                      <li class="flex gap-2"><i data-icon="check" class="w-4 h-4 mt-0.5 shrink-0 text-lagoon-600"></i><span>{{ $item }}</span></li>
                    @endforeach
                  </ul>
                  @if ($package->filledBi('note'))<p class="mt-3 pt-3 border-t border-line text-sm font-bold">{{ $package->bi('note') }}</p>@endif
                </section>
              @endforeach
            </div>
          </div>
        @endif
        <div class="perf-x"></div>
        <div class="p-6 sm:p-7" data-print-split="travellers">
          <h3 class="font-bold mb-3">{{ __('site.booking.travellers') }}</h3>
          {{-- One table per cabin when the booking has several (step 15). A table, not cards: each name has the full row
               width, in its own direction (dir="auto", Arabic or Latin), and breaks only between words.
               Every detail the guest entered for each traveller (booking_travellers): full name, guest type, date of
               birth, gender, nationality; "—" for one left empty. --}}
          @foreach ($groups as [$heading, $travellers])
            @if ($heading)<p class="text-sm font-bold text-muted {{ $loop->first ? '' : 'mt-5' }} mb-2">{{ $heading }}</p>@endif
            <table class="voucher-table w-full text-sm" data-travellers>
              <thead>
                <tr class="text-xs text-muted text-start">
                  <th class="w-8">#</th>
                  <th>{{ __('site.confirmation.traveller_name') }}</th>
                  <th class="w-px">{{ __('site.confirmation.traveller_type') }}</th>
                  <th class="w-px">{{ __('site.confirmation.traveller_dob') }}</th>
                  <th class="w-px">{{ __('site.confirmation.traveller_gender') }}</th>
                  <th class="w-px">{{ __('site.confirmation.traveller_nationality') }}</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($travellers as $t)
                  <tr>
                    <td class="text-muted tabular">{{ $loop->iteration }}</td>
                    <td class="font-bold"><bdi dir="auto">{{ trim($t->first_name.' '.$t->last_name) ?: '—' }}</bdi></td>
                    <td class="whitespace-nowrap"><span class="tag tag-ocean">{{ $bandLabels[$t->band->value] ?? ucfirst($t->band->value) }}</span></td>
                    <td class="whitespace-nowrap tabular" data-dob>{{ $t->date_of_birth ? $date($t->date_of_birth) : '—' }}</td>
                    <td class="whitespace-nowrap">{{ $t->gender ? Bi::value('genders', ucfirst($t->gender->value)) : '—' }}</td>
                    <td class="whitespace-nowrap">{{ filled($t->nationality) ? Bi::value('nationalities', $t->nationality) : '—' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          @endforeach
        </div>
        {{-- The contact details given at booking (one per booking, with the primary guest): email and mobile, LTR
             islands so in Arabic the "+" stays with the digits. Shown only when filled. --}}
        @php
          $contactPhone = trim(trim((string) $booking->contact_dial).' '.preg_replace('/\s+/', '', (string) $booking->contact_phone));
          $contact = array_filter([
              __('site.booking.email') => $booking->contact_email,
              __('site.booking.mobile') => $contactPhone,
          ], 'filled');
        @endphp
        @if ($contact)
          {{-- Paddings in theme.css (#voucher-contact): screen, PDF sheets and print each have their own --}}
          <div id="voucher-contact">
            <h3 class="font-bold mb-3">{{ __('site.booking.contact') }}</h3>
            <dl class="grid sm:grid-cols-2 gap-x-5 gap-y-2 text-sm">
              @foreach ($contact as $label => $value)
                <div><dt class="text-xs font-semibold text-muted">{{ $label }}</dt><dd class="font-bold mt-0.5"><span dir="ltr" class="inline-block max-w-full break-all">{{ $value }}</span></dd></div>
              @endforeach
            </dl>
          </div>
        @endif
        {{-- Step 63: the cancellation policy of a deposit booking (config/cruise_terms.php deposit_cancellation) --}}
        @if ($isDeposit && ! $cancelled && $depositPolicy['rows'])
          <div class="perf-x"></div>
          <div class="p-6 sm:p-7" id="deposit-policy">
            <h3 class="font-bold mb-3">{{ __('site.payment.policy_title') }}</h3>
            <table class="voucher-table w-full text-sm">
              <thead>
                <tr class="text-xs text-muted text-start"><th>{{ __('site.booking.plan_policy_when') }}</th><th>{{ __('site.booking.plan_policy_penalty') }}</th></tr>
              </thead>
              <tbody>
                @foreach ($depositPolicy['rows'] as [$when, $fee])
                  <tr><td class="text-muted">{{ $when }}</td><td class="font-bold">{{ $fee }}</td></tr>
                @endforeach
              </tbody>
            </table>
            @if ($depositPolicy['note'])<p class="text-xs text-muted mt-3">{{ $depositPolicy['note'] }}</p>@endif
          </div>
        @endif
        {{-- Day-by-day itinerary of the booked sailing: day N is departure + N − 1 days (Admin → Cruises → Itinerary) --}}
        @if ($cruise->itinerary->isNotEmpty())
          <div class="perf-x"></div>
          <div class="p-6 sm:p-7" data-print-split="itinerary">
            <h3 class="font-bold mb-3">{{ __('site.confirmation.itinerary') }}</h3>
            <ol class="voucher-itinerary">
              @foreach ($cruise->itinerary as $day)
                <li>
                  <div class="text-xs font-bold text-ocean-700 whitespace-nowrap">
                    {{ __('site.confirmation.day_n', ['n' => $day->day_number]) }}
                    <span class="block text-muted font-semibold">{{ $date($sailing->departure_date->copy()->addDays(max(0, $day->day_number - 1))) }}</span>
                  </div>
                  <div class="min-w-0">
                    {{-- The port, then the times on a line of their own (an isolate in the page direction, so a range
                         reads the same way every day: "10:00 – 16:00", first time on the right in Arabic), then the
                         description. Digits and times evened out by VoucherText (display only). --}}
                    <p class="font-bold">{{ VoucherText::clean(Bi::isArabic() && filled($day->port_ar) ? $day->port_ar : ($day->isAtSea() ? __('site.at_sea') : Bi::port($day->port))) }}</p>
                    @if (filled($time = VoucherText::timeLabel($day)))
                      <p class="voucher-time text-sm font-semibold text-ocean-700" data-time><bdi dir="{{ Bi::isArabic() ? 'rtl' : 'ltr' }}">{{ $time }}</bdi></p>
                    @endif
                    @if (filled($day->tr('description')))<p class="voucher-day-text text-sm text-muted mt-0.5">{{ VoucherText::clean($day->tr('description')) }}</p>@endif
                  </div>
                </li>
              @endforeach
            </ol>
          </div>
        @endif
        {{-- Acknowledgment & approval: the last section, right above the footer banner, on every voucher (screen, print,
             PDF). A plain block in a quiet framed box (theme.css "voucher-ack"), in the page direction; one piece of
             the PDF sheets (never split across two) and break-inside: avoid in print. --}}
        <div id="voucher-acknowledgment">
          <section class="voucher-ack" dir="{{ Bi::isArabic() ? 'rtl' : 'ltr' }}" data-acknowledgment>
            <h3 class="voucher-ack-title font-bold"><i data-icon="shield" class="w-4 h-4"></i>{{ __('site.confirmation.ack_title') }}</h3>
            <p class="voucher-ack-text text-sm">{{ __('site.confirmation.ack_text') }}</p>
          </section>
        </div>
          </td></tr></tbody>
          <tfoot><tr><td><img src="{{ asset('images/voucher/voucher-header.jpg') }}" alt="Cruises@menatours.com.eg · +20 105 562 4433 · 35 Abour Buildings, Salah Salem St, Heliopolis, Cairo" class="voucher-banner voucher-banner-bottom" width="1600" height="255"></td></tr></tfoot>
        </table>
      </article>

      {{-- Download (step 47): a real PDF file made in the browser, not the print dialog, so it is always exactly the
           A4 sheets below (no blank pages, no browser date / URL, whatever the guest's paper size, margins or scale)
           and is saved as "SC2701-WYK6E - Mona Salama - 19-01-2027.pdf" (Booking::voucherFileName()).
           Each sheet: header banner, a small gap, its share of the content, the footer banner at the very bottom.
           The sheets are built off screen from #voucher, turned into pictures by html-to-image (the browser draws
           them itself, so Arabic text, fonts and icons come out exactly as on screen; html2canvas, tried first, broke
           Arabic letters apart and drew all text a few px low), and put one per page with jsPDF.
           Printing (button or Ctrl+P) prints #voucher itself, which the browser paginates (theme.css "Print"). --}}
      <script>
        (() => {
          const fileName = @json($booking->voucherFileName());
          const voucher = document.getElementById('voucher');
          const content = voucher.querySelector('.voucher-frame > tbody > tr > td');
          // The banners: replaced by data: URIs before the sheets are built (dataUri()), so every sheet's picture has
          // them (fetched while drawing, the first sheets could come out without banners)
          let head = voucher.querySelector('.voucher-banner-top').src;
          let foot = voucher.querySelector('.voucher-banner-bottom').src;
          // The site's fonts, from this server (public/assets/fonts/voucher): html-to-image can't read the Google Fonts
          // stylesheet (another site), and without the fonts each sheet was drawn in a wider fallback font, so lines
          // overlapped and labels came apart from their amounts
          const fontsBase = @json(asset('assets/fonts/voucher').'/');

          // Print / "Save as PDF" names the file after the page title: the same name as the download while printing
          const pageTitle = document.title;
          window.addEventListener('beforeprint', () => { document.title = fileName; });
          window.addEventListener('afterprint', () => { document.title = pageTitle; });

          const sheet = () => {
            const s = document.createElement('section');
            s.className = 'voucher-sheet';
            // Sized (1600 × 255), so a banner holds its place even before its picture is drawn
            s.innerHTML = `<img class="voucher-sheet-banner" src="${head}" alt="" width="1600" height="255"><div class="voucher-sheet-body"></div><img class="voucher-sheet-banner voucher-sheet-foot" src="${foot}" alt="" width="1600" height="255">`;
            return s;
          };
          const box = (...nodes) => {
            const d = document.createElement('div');
            d.className = 'voucher-unit';
            nodes.forEach((n) => d.append(n));
            return d;
          };
          // A shell of a section (its wrapper, without children) for the pieces of a split section
          const shell = (section, first) => {
            const s = section.cloneNode(false);
            s.removeAttribute('data-print-split');
            if (!first) s.classList.add('voucher-cont');
            return s;
          };

          // The voucher in pieces that never break across sheets: the blue bar, the trip details, each traveller
          // table (or rows of it, with its header, when it is taller than a sheet), each itinerary day. A dashed
          // separator and a section title stay with the piece after them.
          const pieces = (body, room) => {
            const list = [];
            let lead = null;
            const push = (el) => {
              const unit = lead ? box(lead.cloneNode(true), el) : box(el);
              lead = null;
              body.append(unit);
              list.push(unit);
            };
            for (const section of content.children) {
              if (section.classList.contains('perf-x')) { lead = section; continue; }
              const kind = section.dataset.printSplit;
              if (kind === 'itinerary') {
                const title = section.querySelector('h3');
                [...section.querySelectorAll(':scope > ol > li')].forEach((li, i) => {
                  const s = shell(section, i === 0);
                  if (i === 0) s.append(title.cloneNode(true));
                  const ol = document.createElement('ol');
                  ol.className = 'voucher-itinerary';
                  ol.append(li.cloneNode(true));
                  s.append(ol);
                  push(s);
                });
              } else if (kind === 'travellers') {
                const title = section.querySelector('h3');
                let first = true;
                let groupHeading = null;
                for (const el of section.children) {
                  if (el === title) continue;
                  if (el.tagName !== 'TABLE') { groupHeading = el; continue; }
                  // Rows of this table, as many per piece as fit a sheet
                  const rows = [...el.tBodies[0].rows];
                  while (rows.length) {
                    const s = shell(section, first);
                    if (first) s.append(title.cloneNode(true));
                    if (groupHeading) { s.append(groupHeading.cloneNode(true)); groupHeading = null; }
                    const t = el.cloneNode(false);
                    t.append(el.tHead.cloneNode(true));
                    const tb = document.createElement('tbody');
                    t.append(tb);
                    s.append(t);
                    const unit = lead ? box(lead.cloneNode(true), s) : box(s);
                    body.append(unit);
                    do { tb.append(rows.shift().cloneNode(true)); } while (rows.length && unit.offsetHeight < room);
                    if (unit.offsetHeight > room && tb.rows.length > 1) { rows.unshift(tb.lastElementChild); tb.lastElementChild.remove(); }
                    lead = null;
                    list.push(unit);
                    first = false;
                  }
                }
              } else {
                push(section.cloneNode(true));
              }
            }
            return list;
          };

          // A4 sheets in an off-screen box (drawn, so html-to-image can read it, but never seen): measured in a sheet
          // of the real size, then filled in order; a piece that doesn't fit starts the next sheet.
          const build = () => {
            const out = document.createElement('div');
            out.id = 'voucher-print';
            out.setAttribute('aria-hidden', 'true');
            document.body.append(out);
            const probe = sheet();
            out.append(probe);
            const body = probe.querySelector('.voucher-sheet-body');
            const cs = getComputedStyle(body);
            const room = body.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
            const units = pieces(body, room).map((el) => ({ el, h: el.getBoundingClientRect().height }));
            probe.remove();
            const sheets = [];
            let used = 0;
            for (const { el, h } of units) {
              if (!sheets.length || (used > 0 && used + h > room)) {
                sheets.push(sheet());
                out.append(sheets.at(-1));
                used = 0;
              }
              sheets.at(-1).querySelector('.voucher-sheet-body').append(el);
              used += h;
            }
            return { out, sheets };
          };

          const script = (src) => new Promise((done, fail) => {
            const s = document.createElement('script');
            s.src = src;
            s.onload = done;
            s.onerror = fail;
            document.head.append(s);
          });
          // Loaded and decoded, so html-to-image never draws an image that is not ready yet
          const imagesIn = (el) => Promise.all([...el.querySelectorAll('img')].map((i) => (i.complete ? Promise.resolve() : new Promise((done) => { i.onload = i.onerror = done; }))
            .then(() => (i.decode ? i.decode().catch(() => {}) : null))));
          // A file of this site as a data: URI (the same URL back when it can't be read)
          const dataUri = (url) => fetch(url).then((r) => (r.ok ? r.blob() : Promise.reject(r.status))).then((blob) => new Promise((done, fail) => {
            const reader = new FileReader();
            reader.onload = () => done(reader.result);
            reader.onerror = fail;
            reader.readAsDataURL(blob);
          })).catch(() => url);
          // fonts.css with every font file inside it (once per page)
          let fonts = null;
          const fontEmbedCSS = () => (fonts ??= fetch(fontsBase + 'fonts.css').then((r) => (r.ok ? r.text() : Promise.reject(r.status))).then(async (css) => {
            const files = [...new Set([...css.matchAll(/url\(([^)'"]+)\)/g)].map((m) => m[1]))];
            const inlined = await Promise.all(files.map(async (f) => [f, await dataUri(fontsBase + f)]));
            return inlined.reduce((out, [f, uri]) => out.split(`url(${f})`).join(`url(${uri})`), css);
          }).catch((e) => { fonts = null; throw e; }));
          let libs = null;

          const download = async (button) => {
            const label = button.innerHTML;
            button.disabled = true;
            button.textContent = @json(__('site.confirmation.preparing'));
            let built = null;
            try {
              libs ??= Promise.all([
                window.htmlToImage || script('https://cdnjs.cloudflare.com/ajax/libs/html-to-image/1.11.11/html-to-image.min.js'),
                window.jspdf || script('https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js'),
              ]).catch((e) => { libs = null; throw e; });
              // The fonts (this server's copies, inside the CSS), the banners and the cruise's photo as data: URIs, before
              // the sheets are measured and drawn; a photo that can't be read is left out
              const photo = voucher.querySelector('[data-cruise-image]');
              const [embedCSS] = await Promise.all([
                fontEmbedCSS().catch(() => ''),
                dataUri(head).then((uri) => { head = uri; }),
                dataUri(foot).then((uri) => { foot = uri; }),
                photo && !photo.src.startsWith('data:') ? dataUri(photo.src).then((uri) => { if (uri.startsWith('data:')) photo.src = uri; else photo.remove(); }) : null,
                libs,
              ]);
              if (document.fonts) await document.fonts.ready;
              built = build();
              await imagesIn(built.out);
              const pdf = new window.jspdf.jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4', compress: true });
              // The fonts embedded in every sheet's picture; html-to-image's own reading of the page's stylesheets only
              // if this server's copies could not be read
              const fontCss = embedCSS || await window.htmlToImage.getFontEmbedCSS(built.sheets[0]);
              for (const [i, s] of built.sheets.entries()) {
                const canvas = await window.htmlToImage.toCanvas(s, { pixelRatio: 2, backgroundColor: '#ffffff', fontEmbedCSS: fontCss });
                if (i) pdf.addPage('a4', 'portrait');
                // The sheet is 210 × 296 mm: the page is 297 mm, so 1 mm of white under the footer banner
                pdf.addImage(canvas.toDataURL('image/jpeg', 0.92), 'JPEG', 0, 0, 210, 296, undefined, 'FAST');
              }
              pdf.setProperties({ title: fileName });
              pdf.save(fileName + '.pdf');
            } catch (e) {
              // The libraries could not load (offline, blocked): the print dialog, with the same file name
              console.error(e);
              window.print();
            } finally {
              built?.out.remove();
              button.disabled = false;
              button.innerHTML = label;
            }
          };
          // (the button comes after this script)
          document.addEventListener('click', (e) => {
            const button = e.target.closest('#voucher-download');
            if (button && !button.disabled) download(button);
          });
        })();
      </script>

      <div class="mt-8 flex flex-wrap justify-center gap-3 no-print">
        <button type="button" id="voucher-download" class="btn btn-accent"><i data-icon="download" class="w-5 h-5"></i> {{ __('site.confirmation.download') }}</button>
        <button type="button" class="btn btn-outline" onclick="window.print()"><i data-icon="printer" class="w-5 h-5"></i> {{ __('site.confirmation.print') }}</button>
        <a href="{{ route('account') }}#bookings" class="btn btn-outline">{{ __('site.confirmation.view_in_account') }}</a>
        <a href="{{ route('home') }}" class="btn btn-ghost">{{ __('site.confirmation.home') }}</a>
      </div>
    </div>
  </main>
@endsection
