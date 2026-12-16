{{-- To the guest after booking (App\Mail\BookingConfirmed), in the language they booked in. Also the email of a
     booking staff restored (App\Mail\BookingRestored, step 57: $restored): its own title and intro, and its new hold
     in a box of its own right under the reference. --}}
@extends('mail.layout')
@use('App\Mail\BookingEmailData')

@php
  $d = BookingEmailData::make($booking);
  $guest = $booking->primaryTraveller();
  $rtl = app()->getLocale() === 'ar';
  $restored = $restored ?? false;
  // The agent's copy of a restore greets the agent
  $name = ($greet ?? null) ?: $guest?->first_name;
  $hold = $booking->holdForDisplay();
  // Step 63: with online payment on, the next step is paying what is due now (deposit or full) on the voucher page
  $payable = $booking->amountPayableNow();
  $payOnline = $payable > 0 && app(\App\Services\OnlinePayments::class)->enabled();
  $voucherUrl = \App\Http\Controllers\BookingController::signedConfirmationUrl($booking);
@endphp

@section('title', __($restored ? 'emails.restored_title' : 'emails.guest_title'))
@section('preheader', __($restored ? 'emails.restored_subject' : 'emails.guest_subject', ['ref' => $booking->reference]))
@section('footer_note', __('emails.footer_why'))

@section('content')
  <h1 style="margin:0 0 8px;font-size:24px;line-height:1.3;color:#124A80;">{{ __($restored ? 'emails.restored_title' : 'emails.guest_title') }}</h1>
  @if ($name)<p style="margin:0 0 6px;">{{ __('emails.guest_greeting', ['name' => $name]) }}</p>@endif
  <p style="margin:0 0 18px;color:#3A4B5C;">{{ $restored ? __('emails.restored_intro', ['ref' => $booking->reference]) : __('emails.guest_intro') }}</p>

  {{-- Reference card --}}
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#155C9E;border-radius:12px;">
    <tr>
      <td style="padding:16px 18px;color:#FFFFFF;text-align:{{ $rtl ? 'right' : 'left' }};">
        <div style="font-size:12px;color:#BFD6EC;">{{ __('emails.reference') }}</div>
        <div style="font-size:24px;font-weight:700;letter-spacing:1px;" dir="ltr">{{ $booking->reference }}</div>
      </td>
      <td style="padding:16px 18px;color:#FFFFFF;text-align:{{ $rtl ? 'left' : 'right' }};">
        <div style="font-size:12px;color:#BFD6EC;">{{ __('emails.total') }}</div>
        <div style="font-size:20px;font-weight:700;" dir="ltr">{{ $d['total'] }}</div>
      </td>
    </tr>
  </table>

  {{-- Restored with nothing paid (step 57): the new hold, plainly, before anything else --}}
  @if ($restored && $hold)
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px;background:#FFF4E5;border:2px solid #F7941D;border-radius:12px;">
      <tr>
        <td style="padding:14px 18px;font-size:14px;color:#5A3A08;text-align:{{ $rtl ? 'right' : 'left' }};">
          <div style="font-size:16px;font-weight:700;margin-bottom:4px;">{{ __('emails.restored_hold_title', ['hours' => $hold['hours']]) }}</div>
          <div style="font-weight:600;">{{ __('emails.restored_hold', ['hours' => $hold['hours'], 'date' => $hold['until']->translatedFormat('j M Y'), 'time' => $hold['until']->format('H:i')]) }}</div>
        </td>
      </tr>
    </table>
  @endif

  {{-- What happens next (a restored booking that is already fully paid has nothing next to arrange) --}}
  @if (! $restored || $booking->amountDue() > 0)
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px;background:#FFF4E5;border-radius:12px;">
    <tr>
      <td style="padding:14px 18px;font-size:14px;color:#5A3A08;text-align:{{ $rtl ? 'right' : 'left' }};">
        <div style="font-weight:700;margin-bottom:4px;">{{ __('emails.next_title') }}</div>
        {{-- Our own text; the phone number put into it is escaped --}}
        @if ($payOnline)
          {{ __('emails.next_pay_online', ['amount' => $booking->chargeLabel($payable)]) }}
          <div style="margin-top:10px;"><a href="{{ $voucherUrl }}" style="display:inline-block;padding:9px 22px;background:#155C9E;border-radius:999px;color:#FFFFFF;font-weight:700;text-decoration:none;" data-pay-online>{{ __('emails.pay_online_button', ['amount' => $booking->chargeLabel($payable)]) }}</a></div>
        @else
          {!! __('emails.next_contact', ['hours' => (int) config('cruise.payment_contact_hours'), 'phone' => '<b dir="ltr">&#x2066;'.e($d['contact']['phone']).'&#x2069;</b>']) !!}
          {{ __('emails.next_no_online') }}
        @endif
        @if ($hold && ! $restored)
          <div style="margin-top:8px;font-weight:700;">{{ __('emails.hold_note', ['hours' => $hold['hours'], 'date' => $hold['until']->translatedFormat('j M Y'), 'time' => $hold['until']->format('H:i')]) }}</div>
        @endif
      </td>
    </tr>
  </table>
  @endif

  {{-- Booked without an account: one was made for them (App\Services\GuestAccounts) --}}
  @if (! empty($password))
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px;background:#F4F8FC;border:1px solid #D6E4F2;border-radius:12px;">
      <tr>
        <td style="padding:16px 20px;text-align:{{ $rtl ? 'right' : 'left' }};">
          <div style="font-size:16px;font-weight:700;color:#124A80;margin-bottom:4px;">{{ __('emails.new_account_title') }}</div>
          <p style="margin:0 0 14px;font-size:14px;color:#3A4B5C;">{{ __('emails.new_account_intro') }}</p>
          <p style="margin:0 0 4px;font-size:13px;color:#5B6B7C;">{{ __('emails.agent_email') }}</p>
          <p style="margin:0 0 12px;font-size:16px;font-weight:700;" dir="ltr">{{ $booking->contact_email }}</p>
          <p style="margin:0 0 4px;font-size:13px;color:#5B6B7C;">{{ __('emails.agent_password') }}</p>
          <p style="margin:0 0 14px;font-size:18px;font-weight:700;font-family:Consolas,Menlo,monospace;letter-spacing:1px;" dir="ltr">{{ $password }}</p>
          <table role="presentation" cellpadding="0" cellspacing="0">
            <tr>
              <td style="background:#155C9E;border-radius:999px;">
                <a href="{{ route('login') }}" style="display:inline-block;padding:10px 24px;color:#FFFFFF;font-weight:700;font-size:14px;text-decoration:none;">{{ __('emails.new_account_button') }}</a>
              </td>
            </tr>
          </table>
          <p style="margin:12px 0 0;font-size:12px;color:#5B6B7C;">{{ __('emails.new_account_change_password') }}</p>
          {{-- For mail apps that strip the button --}}
          <p style="margin:6px 0 0;font-size:12px;color:#8494A5;word-break:break-all;" dir="ltr">{{ route('login') }}</p>
        </td>
      </tr>
    </table>
  @endif

  @include('mail.partials.booking-details', ['d' => $d])

  {{-- The packages of the sailing (Admin → Cruises → Packages): "You can also enjoy the …", not in the price --}}
  @php($packages = $booking->sailing?->packages() ?? collect())
  @if ($packages->isNotEmpty())
    <div style="height:18px;line-height:18px;">&nbsp;</div>
    @foreach ($packages as $package)
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E3EAF1;border-radius:12px;margin-bottom:12px;">
        <tr>
          <td style="padding:14px 16px;text-align:{{ $rtl ? 'right' : 'left' }};">
            <div style="font-weight:700;font-size:16px;color:#124A80;">{{ __('emails.package_offer', ['name' => $package->tr('name')]) }}</div>
            @if ($package->filledBi('description'))<div style="margin-top:4px;font-size:13px;color:#5B6B7C;">{{ $package->bi('description') }}</div>@endif
            <ul style="margin:10px 0 0;padding-{{ $rtl ? 'right' : 'left' }}:18px;font-size:14px;color:#1B2A3A;">
              @foreach ($package->itemsText() as $item)
                <li style="margin:0 0 4px;">{{ $item }}</li>
              @endforeach
            </ul>
            @if ($package->filledBi('note'))<div style="margin-top:8px;font-size:13px;font-weight:700;">{{ $package->bi('note') }}</div>@endif
          </td>
        </tr>
      </table>
    @endforeach
  @endif

  <table role="presentation" cellpadding="0" cellspacing="0" style="margin:28px auto 8px;">
    <tr>
      <td style="background:#F7941D;border-radius:999px;">
        <a href="{{ $voucherUrl }}" style="display:inline-block;padding:13px 30px;color:#1B2A3A;font-weight:700;font-size:15px;text-decoration:none;">{{ __('emails.view_booking') }}</a>
      </td>
    </tr>
  </table>

  <p style="margin:20px 0 0;font-size:13px;color:#5B6B7C;">{{ __('emails.next_documents') }}</p>
  <p style="margin:8px 0 0;font-size:13px;color:#5B6B7C;">{{ __('emails.questions') }}</p>

  {{-- Last, right before the footer (step 43) --}}
  @include('mail.partials.cancellation-policy', ['booking' => $booking])
@endsection
