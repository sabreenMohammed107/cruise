{{-- "Cancellation & modification policy" at the end of the guest's booking email (step 43), in the email's language.
     The words come from config/cruise_terms.php through App\Support\Terms::emailPolicy(), the same source as the
     /terms page and the booking pop-up; the link opens the full policy (/terms#cancellation) in the same language. --}}
@php
  $rtl = app()->getLocale() === 'ar';
  $start = $rtl ? 'right' : 'left';
  $p = \App\Support\Terms::emailPolicy($rtl);
  // Step 63: a deposit booking gets the deposit policy's periods and fees, and the line about the balance
  $deposit = isset($booking) && $booking->isDepositPlan() ? \App\Support\Terms::depositCancellation($rtl) : null;
  if ($deposit) {
      $p['cancellation'] = $deposit['rows'];
      $p['notes'] = array_values(array_filter([$deposit['note'], ...$p['notes']]));
  }
  $cell = "padding:8px 12px;border-top:1px solid #E3EAF1;font-size:13px;vertical-align:top;text-align:{$start};";
  $list = "margin:6px 0 0;padding-{$start}:18px;padding-" . ($rtl ? 'left' : 'right') . ":0;font-size:13px;line-height:1.6;color:#3A4B5C;";
@endphp

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:28px;border:1px solid #E3EAF1;border-radius:12px;" data-cancellation-policy>
  <tr>
    <td style="padding:16px 18px;text-align:{{ $start }};">
      <h2 style="margin:0 0 10px;font-size:16px;font-weight:700;color:#124A80;">{{ $deposit ? __('emails.deposit_policy_title') : __('emails.policy_title') }}</h2>

      @if ($p['cancellation'])
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E3EAF1;border-radius:10px;border-collapse:separate;">
          <tr>
            <td style="padding:8px 12px;background:#F5F8FB;font-size:12px;font-weight:700;color:#5B6B7C;text-align:{{ $start }};border-top-{{ $start }}-radius:10px;">{{ __('ui.terms.when') }}</td>
            <td style="padding:8px 12px;background:#F5F8FB;font-size:12px;font-weight:700;color:#5B6B7C;text-align:{{ $start }};border-top-{{ $rtl ? 'left' : 'right' }}-radius:10px;">{{ __('ui.terms.penalty') }}</td>
          </tr>
          @foreach ($p['cancellation'] as [$when, $penalty])
            <tr>
              <td style="{{ $cell }}color:#3A4B5C;">{{ $when }}</td>
              <td style="{{ $cell }}font-weight:700;color:#1B2A3A;">{{ $penalty }}</td>
            </tr>
          @endforeach
        </table>
      @endif

      @if ($p['notes'])
        <ul style="{{ $list }}">
          @foreach ($p['notes'] as $note)<li>{{ $note }}</li>@endforeach
        </ul>
      @endif

      @if ($p['changes'])
        <p style="margin:14px 0 0;font-size:14px;font-weight:700;color:#1B2A3A;">{{ __('emails.policy_changes') }}</p>
        <p style="margin:4px 0 0;font-size:13px;line-height:1.6;color:#3A4B5C;">{{ $p['changes']['text'] }}</p>
        <ul style="{{ $list }}">
          @foreach ($p['changes']['items'] as $item)<li>{{ $item }}</li>@endforeach
        </ul>
      @endif

      <p style="margin:14px 0 0;font-size:13px;">
        <a href="{{ $p['url'] }}" style="color:#155C9E;font-weight:700;text-decoration:underline;">{{ __('emails.policy_link') }}</a>
      </p>
      {{-- For mail apps that strip links --}}
      <p style="margin:4px 0 0;font-size:12px;color:#8494A5;word-break:break-all;" dir="ltr">{{ $p['url'] }}</p>
    </td>
  </tr>
</table>
