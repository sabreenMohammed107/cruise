{{-- Step 63: a payment was received (App\Mail\PaymentReceived): recorded by staff, or paid online. Guest: the booked
     currency, what is left and by when, the voucher link. Team ($team, online payments only): USD. --}}
@extends('mail.layout')
@use('App\Mail\BookingEmailData')

@php
  $d = BookingEmailData::make($booking, team: $team);
  $guest = $booking->primaryTraveller();
  $rtl = app()->getLocale() === 'ar';
  $start = $rtl ? 'right' : 'left';
  $amountText = $team ? BookingEmailData::money($amount) : $booking->chargeLabel($amount);
  $intro = $team
      ? __('emails.paid_team_intro', ['ref' => $booking->reference, 'purpose' => $purpose, 'amount' => $amountText, 'charge' => $charge ?? $amountText])
      : __($purpose === 'deposit' ? 'emails.paid_deposit_intro' : 'emails.paid_intro', ['ref' => $booking->reference, 'amount' => $amountText]);
  $left = $booking->amountDue();
@endphp

@section('title', __('emails.paid_title'))
@section('preheader', $intro)
@section('footer_note', __('emails.footer_why'))

@section('content')
  <h1 style="margin:0 0 8px;font-size:24px;line-height:1.3;color:#124A80;">{{ __('emails.paid_title') }}</h1>
  @if (! $team && $guest)<p style="margin:0 0 6px;">{{ __('emails.guest_greeting', ['name' => $guest->first_name]) }}</p>@endif
  <p style="margin:0 0 18px;color:#3A4B5C;">{{ $intro }}</p>

  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#E3F5EE;border-radius:12px;">
    <tr>
      <td style="padding:14px 18px;font-size:14px;color:#0E4B36;text-align:{{ $start }};">
        @if ($left > 0)
          {{-- With a balance due date (deposit plan): by when; otherwise part paid, pending until the rest is paid --}}
          <div style="font-weight:700;">{{ $booking->balance_due_date
              ? __('emails.paid_balance_left', ['amount' => $d['due'], 'date' => $booking->balance_due_date->translatedFormat('j F Y')])
              : __('emails.paid_partial_left', ['amount' => $d['due']]) }}</div>
          @if ($booking->isDepositPlan())<div style="margin-top:6px;">{{ __('emails.deposit_warning', ['days' => (int) config('cruise.deposit.balance_days')]) }}</div>@endif
        @else
          <div style="font-weight:700;">{{ __('emails.paid_in_full') }}</div>
        @endif
      </td>
    </tr>
  </table>

  @include('mail.partials.booking-details', ['d' => $d, 'team' => $team])

  <table role="presentation" cellpadding="0" cellspacing="0" style="margin:28px auto 8px;">
    <tr>
      <td style="background:#F7941D;border-radius:999px;">
        <a href="{{ $team ? route('admin.bookings.show', $booking) : \App\Http\Controllers\BookingController::signedConfirmationUrl($booking) }}" style="display:inline-block;padding:13px 30px;color:#1B2A3A;font-weight:700;font-size:15px;text-decoration:none;">{{ __('emails.view_booking') }}</a>
      </td>
    </tr>
  </table>
  @unless ($team)
    <p style="margin:20px 0 0;font-size:13px;color:#5B6B7C;">{{ __('emails.questions') }}</p>
  @endunless
@endsection
