{{-- Step 63: the balance of a deposit booking is due soon (7 and 3 days before bookings.balance_due_date), or, for
     the team only, overdue (App\Mail\BalanceReminder, command bookings:balance-reminders). --}}
@extends('mail.layout')
@use('App\Mail\BookingEmailData')

@php
  $d = BookingEmailData::make($booking, team: $team);
  $guest = $booking->primaryTraveller();
  $rtl = app()->getLocale() === 'ar';
  $start = $rtl ? 'right' : 'left';
  $dueDate = $booking->balance_due_date?->translatedFormat('j F Y') ?? '—';
  $vars = ['ref' => $booking->reference, 'date' => $dueDate, 'days' => $days];
  $intro = match (true) {
      $team && $overdue => __('emails.overdue_team_intro', $vars),
      $team => __('emails.reminder_team_intro', $vars),
      default => __('emails.reminder_intro', $vars),
  };
  $payOnline = ! $team && app(\App\Services\OnlinePayments::class)->enabled();
@endphp

@section('title', __('emails.reminder_title'))
@section('preheader', $intro)
@section('footer_note', __('emails.footer_why'))

@section('content')
  <h1 style="margin:0 0 8px;font-size:24px;line-height:1.3;color:#124A80;">{{ __('emails.reminder_title') }}</h1>
  @if (! $team && $guest)<p style="margin:0 0 6px;">{{ __('emails.guest_greeting', ['name' => $guest->first_name]) }}</p>@endif
  <p style="margin:0 0 18px;color:#3A4B5C;">{{ $intro }}</p>

  {{-- What is left, by when --}}
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FFF4E5;border:2px solid #F7941D;border-radius:12px;">
    <tr>
      <td style="padding:14px 18px;text-align:{{ $start }};">
        <div style="font-size:12px;color:#5A3A08;">{{ __('emails.remaining_line') }}</div>
        <div style="font-size:24px;font-weight:700;color:#5A3A08;" dir="ltr">{{ $d['due'] }}</div>
        <div style="margin-top:4px;font-size:14px;font-weight:700;color:#5A3A08;">{{ __('emails.due_line') }}: {{ $dueDate }}</div>
      </td>
    </tr>
  </table>

  @include('mail.partials.booking-details', ['d' => $d, 'team' => $team])

  <table role="presentation" cellpadding="0" cellspacing="0" style="margin:28px auto 8px;">
    <tr>
      <td style="background:#F7941D;border-radius:999px;">
        <a href="{{ $team ? route('admin.bookings.show', $booking) : \App\Http\Controllers\BookingController::signedConfirmationUrl($booking) }}" style="display:inline-block;padding:13px 30px;color:#1B2A3A;font-weight:700;font-size:15px;text-decoration:none;" data-reminder-button>{{ $team ? __('emails.view_booking') : ($payOnline ? __('emails.reminder_button') : __('emails.view_booking')) }}</a>
      </td>
    </tr>
  </table>

  @unless ($team)
    <p style="margin:20px 0 0;font-size:13px;color:#5B6B7C;">{{ __('emails.reminder_offline') }}</p>
    @include('mail.partials.cancellation-policy', ['booking' => $booking])
  @endunless
@endsection
