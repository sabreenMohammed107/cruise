{{-- Step 48: the flash offer pop-up (App\Services\FlashOfferService::popup(), shared by AppServiceProvider with
     layouts.app). Shown once per tab session per offer window (assets/js/flash-offer.js), then a floating gift button
     with the countdown reopens it while the window runs. "Claim" keeps the code in the session and the browser, copies
     it, and the cruise / booking pages apply it on their own. --}}
@if (! empty($flashOffer))
  @php($f = $flashOffer)
  <div id="flash-offer" class="modal flash-offer" aria-hidden="true"
       data-id="{{ $f['id'] }}" data-code="{{ $f['code'] }}" data-ends="{{ $f['endsAtMs'] }}" data-server-now="{{ $f['serverNowMs'] }}"
       data-claimed="{{ $f['claimed'] ? '1' : '0' }}" data-claim-url="{{ route('flash.claim') }}">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-panel flash-panel" role="dialog" aria-modal="true" aria-labelledby="flash-offer-headline" style="--modal-w:320px">
      <button type="button" class="flash-close" data-modal-close aria-label="{{ __('ui.close') }}">
        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
      </button>

      <div class="flash-hero">
        <span class="flash-gift" aria-hidden="true">
          <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>
        </span>
        <p class="flash-title">{{ $f['title'] }}</p>
        <p id="flash-offer-headline" class="flash-headline">{{ $f['headline'] }}</p>
        @if ($f['description'])<p class="flash-desc">{{ $f['description'] }}</p>@endif
        {{-- Step 58: where a limited code works, under the admin's own description --}}
        @if (! empty($f['scope']))<p class="flash-desc flash-scope">{{ $f['scope'] }}</p>@endif
      </div>

      <div class="flash-body">
        @if ($f['endsAtMs'])
          <div class="flash-timer" data-flash-timer>
            <p class="flash-timer-label">{{ __('site.flash.ends_in') }}</p>
            <div class="flash-clock" dir="ltr" role="timer" aria-live="off">
              <span class="flash-unit" data-unit="d" hidden><b data-d>0</b><small>{{ __('site.flash.days') }}</small></span>
              <span class="flash-sep" data-unit="d" hidden>:</span>
              <span class="flash-unit"><b data-h>00</b><small>{{ __('site.flash.hours') }}</small></span>
              <span class="flash-sep">:</span>
              <span class="flash-unit"><b data-m>00</b><small>{{ __('site.flash.minutes') }}</small></span>
              <span class="flash-sep">:</span>
              <span class="flash-unit"><b data-s>00</b><small>{{ __('site.flash.seconds') }}</small></span>
            </div>
          </div>
        @endif

        <div class="flash-coupon">
          <span class="flash-coupon-label">{{ __('site.flash.your_code') }}</span>
          <span class="flash-coupon-code" dir="ltr">{{ $f['code'] }}</span>
        </div>

        <button type="button" class="btn btn-accent w-full mt-3.5" data-flash-claim>
          <span data-flash-claim-text>{{ $f['claimed'] ? __('site.flash.claimed_button') : __('site.flash.claim') }}</span>
        </button>
        <button type="button" class="btn btn-outline flash-later w-full mt-2" data-modal-close>{{ __('site.flash.later') }}</button>

        @if ($f['terms'])<p class="flash-terms">{{ $f['terms'] }}</p>@endif
      </div>
    </div>
  </div>

  {{-- Reopens the pop-up while the offer runs (bottom start corner: the assistant and WhatsApp are at the end) --}}
  <button type="button" id="flash-chip" class="flash-chip" hidden aria-controls="flash-offer"
          aria-label="{{ $f['headline'] }} · {{ __('site.flash.reopen') }}">
    <span class="flash-chip-icon" aria-hidden="true">
      <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>
    </span>
    <span class="flash-chip-text">
      <span class="flash-chip-title">{{ $f['headline'] }}</span>
      @if ($f['endsAtMs'])<span class="flash-chip-time" dir="ltr" data-flash-chip-time>--:--:--</span>@endif
    </span>
  </button>
@endif
