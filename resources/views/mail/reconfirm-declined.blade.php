{{-- To the agent: the team declined their request to reconfirm a booking cancelled for non-payment
     (App\Mail\ReconfirmDeclined). The booking stays cancelled; the reason, when the team gave one; a link to the booking
     in the agent portal. --}}
@extends('mail.layout')

@section('title', __('emails.reconfirm_declined_title'))
@section('preheader', __('emails.reconfirm_declined_subject', ['ref' => $booking->reference]))
@section('footer_note', __('emails.reconfirm_declined_footer'))

@section('content')
  <h1 style="margin:0 0 8px;font-size:24px;line-height:1.3;color:#124A80;">{{ __('emails.reconfirm_declined_title') }}</h1>
  @if ($name)<p style="margin:0 0 6px;">{{ __('emails.guest_greeting', ['name' => $name]) }}</p>@endif
  <p style="margin:0 0 18px;color:#3A4B5C;">{!! __('emails.reconfirm_declined_intro', ['ref' => '<b dir="ltr">'.e($booking->reference).'</b>']) !!}</p>

  <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="margin:0 0 20px;background:#F4F8FC;border-radius:12px;">
    <tr><td style="padding:16px 20px;font-size:14px;">
      <p style="margin:0 0 4px;color:#5B6B7C;">{{ __('emails.reconfirm_declined_booking') }}</p>
      <p style="margin:0 0 10px;font-size:16px;font-weight:700;" dir="ltr">{{ $booking->reference }}</p>
      @if ($booking->sailing)
        <p style="margin:0 0 4px;">{{ $booking->sailing->cruise?->tr('name') }} · <span dir="ltr">{{ $booking->sailing->departure_date?->translatedFormat('j M Y') }}</span></p>
      @endif
      @if ($guest)<p style="margin:0;color:#5B6B7C;">{{ $guest }}</p>@endif
    </td></tr>
  </table>

  @if (filled($reason))
    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="margin:0 0 20px;background:#FDF0F0;border-radius:12px;">
      <tr><td style="padding:16px 20px;color:#8E1F1F;">
        <p style="margin:0 0 4px;font-weight:700;">{{ __('emails.reconfirm_declined_reason') }}</p>
        <p style="margin:0;white-space:pre-line;">{{ $reason }}</p>
      </td></tr>
    </table>
  @endif

  <p style="margin:0 0 8px;color:#3A4B5C;">{{ __('emails.reconfirm_declined_next') }}</p>

  <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px auto;">
    <tr>
      <td style="background:#F7941D;border-radius:999px;">
        <a href="{{ $url }}" style="display:inline-block;padding:13px 30px;color:#1B2A3A;font-weight:700;font-size:15px;text-decoration:none;">{{ __('emails.reconfirm_declined_button') }}</a>
      </td>
    </tr>
  </table>
  {{-- For mail apps that strip the button --}}
  <p style="margin:16px 0 0;font-size:12px;color:#8494A5;word-break:break-all;" dir="ltr">{{ $url }}</p>
@endsection
