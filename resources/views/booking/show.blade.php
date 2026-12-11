{{-- Converted from legacy-html/booking.html. Words: lang/{en,ar}/site.php → booking (booking.js reads the same keys). --}}
@extends('layouts.app')

@section('title', __('site.booking.title'))
@section('robots', 'noindex,follow')
@section('nav', 'catalog')

@section('content')

  <main class="flex-1">
  @if ($paused)
    {{-- Admin → Cruises → "Pause All Cruise Bookings" (App\Support\BookingPause): no form, no booking.js --}}
    <section id="booking-paused" class="max-w-xl mx-auto px-4 py-20 text-center" role="status">
      <span class="inline-grid place-items-center w-16 h-16 rounded-2xl bg-sun-50 text-sun-600"><i data-icon="alert" class="w-8 h-8"></i></span>
      <h1 class="font-display font-bold text-2xl mt-5">{{ __('site.booking.paused_title') }}</h1>
      <p class="text-muted mt-2">{{ __('site.booking.paused') }}</p>
      <div class="mt-6 flex flex-wrap justify-center gap-3">
        <a href="{{ route('cruises.index') }}" class="btn btn-primary">{{ __('site.booking.paused_browse') }}</a>
      </div>
    </section>
  @else
    <!-- =========================================================
         STEPPER
         ========================================================= -->
    <div class="bg-white border-b border-line">
      <div class="max-w-site mx-auto px-4 sm:px-6 py-5 flex flex-wrap items-center justify-between gap-4">
        <a href="#" id="back-to-details" class="btn btn-ghost btn-sm -ms-3"><i data-icon="arrow-left" class="w-4 h-4 rtl:rotate-180"></i> {{ __('site.booking.back_to_cabins') }}</a>
        <ol class="flex items-center gap-2 sm:gap-3 text-sm font-semibold" aria-label="{{ __('site.booking.steps') }}" id="stepper">
          <li class="step flex items-center gap-2" data-step="guests"><span class="step-dot">1</span><span class="hidden sm:inline">{{ __('site.booking.step_guests') }}</span></li>
          <li class="w-6 sm:w-10 h-0.5 bg-line" aria-hidden="true"></li>
          <li class="step flex items-center gap-2" data-step="review"><span class="step-dot">2</span><span class="hidden sm:inline">{{ __('site.booking.step_review') }}</span></li>
        </ol>
      </div>
    </div>

    <!-- Empty state when no sailing is in the booking session -->
    <section id="no-booking" class="hidden max-w-xl mx-auto px-4 py-20 text-center">
      <span class="inline-grid place-items-center w-16 h-16 rounded-2xl bg-ocean-50 text-ocean-600"><i data-icon="ship" class="w-8 h-8"></i></span>
      <h1 class="font-display font-bold text-2xl mt-5">{{ __('site.booking.empty_title') }}</h1>
      <p class="text-muted mt-2">{{ __('site.booking.empty_text') }}</p>
      <div class="mt-6 flex flex-wrap justify-center gap-3">
        <a href="{{ route('cruises.index') }}" class="btn btn-primary">{{ __('site.booking.browse') }}</a>
        <button id="load-demo" class="btn btn-outline">{{ __('site.booking.load_demo') }}</button>
      </div>
    </section>

    {{-- The cruise in the booking session is paused on its own (Admin → Cruises; booking.js shows this, not the form) --}}
    <section id="cruise-paused" class="hidden max-w-xl mx-auto px-4 py-20 text-center" role="status">
      <span class="inline-grid place-items-center w-16 h-16 rounded-2xl bg-sun-50 text-sun-600"><i data-icon="alert" class="w-8 h-8"></i></span>
      <h1 class="font-display font-bold text-2xl mt-5">{{ __('site.booking.cruise_paused_title') }}</h1>
      <p class="text-muted mt-2">{{ __('site.booking.cruise_paused') }}</p>
      <div class="mt-6 flex flex-wrap justify-center gap-3">
        <a href="{{ route('cruises.index') }}" class="btn btn-outline" data-cruise-paused-back>{{ __('site.booking.cruise_paused_back') }}</a>
        <a href="{{ route('cruises.index') }}" class="btn btn-primary">{{ __('site.booking.paused_browse') }}</a>
      </div>
    </section>

    <div id="flow" class="hidden max-w-site mx-auto px-4 sm:px-6 pt-8 pb-24 lg:pb-8 grid lg:grid-cols-[minmax(0,1fr)_340px] xl:grid-cols-[minmax(0,1fr)_380px] gap-6 xl:gap-8 items-start">
      <div class="min-w-0">

        <!-- =========================================================
             STEP 1 — GUEST DETAILS
             ========================================================= -->
        <section data-view="guests" hidden>
          <h1 class="font-display font-bold text-2xl sm:text-3xl">{{ __('site.booking.whos_sailing') }}</h1>
          <p class="text-muted mt-2 max-w-[62ch]">{{ __('site.booking.whos_sailing_intro') }}</p>
          <form id="guests-form" class="mt-6 grid gap-5" novalidate>
            {{-- booking.js: one section per cabin, each with a row of traveller tabs that scrolls sideways when it doesn't fit --}}
            <div id="traveller-forms" class="grid gap-5"></div>
            <div id="form-error" class="hidden rounded-2xl border border-[#C42F2F]/30 bg-[#FDF0F0] p-4 text-sm text-[#8E1F1F] font-semibold" role="alert"></div>
            <div class="flex flex-wrap justify-between gap-3">
              <a href="#" class="btn btn-outline" data-back-details>{{ __('site.booking.back') }}</a>
              <button type="submit" class="btn btn-accent btn-lg">{{ __('site.booking.review_booking') }}</button>
            </div>
          </form>
        </section>

        <!-- =========================================================
             STEP 2 — REVIEW & CONFIRM (no online payment: confirming completes the booking)
             ========================================================= -->
        <section data-view="review" hidden>
          <h1 class="font-display font-bold text-2xl sm:text-3xl">{{ __('site.booking.review_title') }}</h1>
          <p class="text-muted mt-2">{{ __('site.booking.review_intro') }}</p>
          <div id="review" class="mt-6 grid gap-5"></div>

          {{-- Visas, check-in, prohibited items: Admin → Cruise pages → Pre-boarding guide → Booking page --}}
          @if ($notice->is_visible)
            <details class="group mt-5 rounded-[20px] border border-sun-300 bg-sun-50" id="booking-notice" open>
              <summary class="list-none flex items-center justify-between gap-4 p-5 sm:p-6 cursor-pointer">
                <span class="flex items-center gap-3">
                  <span class="grid place-items-center w-10 h-10 rounded-xl bg-white text-sun-600 shrink-0"><i data-icon="alert" class="w-5 h-5"></i></span>
                  <span class="font-display font-bold text-lg">{{ $notice->bi('title') }}</span>
                </span>
                <i data-icon="chevron-down" class="w-5 h-5 text-muted shrink-0 transition group-open:rotate-180"></i>
              </summary>
              <div class="px-5 sm:px-6 pb-5 sm:pb-6">
                @if ($notice->filledBi('body'))<p class="text-ink/80 leading-relaxed">{{ $notice->bi('body') }}</p>@endif
                <ul class="mt-4 grid gap-4 sm:grid-cols-2">
                  @foreach ($notice->items as $item)
                    <li class="flex gap-3 items-start">
                      <span class="grid place-items-center w-9 h-9 rounded-lg bg-white text-{{ $item->tone }}-600 shrink-0"><i data-icon="{{ $item->icon ?: 'info' }}" class="w-5 h-5"></i></span>
                      <span class="min-w-0"><span class="block font-bold">{{ $item->bi('title') }}</span>@if ($item->filledBi('text'))<span class="block text-sm text-muted mt-0.5 leading-relaxed">{{ $item->bi('text') }}</span>@endif</span>
                    </li>
                  @endforeach
                </ul>
                @if ($notice->filledBi('primary_label'))
                  <a href="{{ $notice->primaryHref() }}" target="_blank" class="inline-flex items-center gap-1.5 mt-5 font-bold text-ocean-600 hover:text-ocean-700">{{ $notice->bi('primary_label') }} <i data-icon="external" class="w-4 h-4"></i></a>
                @endif
              </div>
            </details>
          @endif

          <div class="card p-5 sm:p-6 mt-5">
            <label class="flex items-start gap-3 cursor-pointer">
              <input type="checkbox" id="agree" class="check mt-0.5">
              <span class="text-[0.95rem]">{!! __('site.booking.agree', [
                  'terms' => '<a href="'.e(route('terms.index')).'" class="font-bold text-ocean-600 underline" data-terms="terms">'.e(__('site.booking.terms_link')).'</a>',
                  'cancellation' => '<a href="'.e(route('terms.index')).'#cancellation" class="font-bold text-ocean-600 underline" data-terms="cancellation">'.e(__('site.booking.cancellation_link')).'</a>',
              ]) !!}</span>
            </label>
            <p class="err" id="agree-err">{{ __('site.booking.errors.agree') }}</p>
          </div>

          <div class="mt-6 flex flex-wrap justify-between gap-3">
            <button class="btn btn-outline" data-goto="guests"><i data-icon="edit" class="w-4 h-4"></i> {{ __('site.booking.back_edit') }}</button>
            <button class="btn btn-accent btn-lg" id="confirm-btn"><i data-icon="check" class="w-5 h-5"></i> <span>{{ __('site.booking.confirm') }}</span></button>
          </div>
        </section>

      </div>

      <!-- =========================================================
           BOOKING SUMMARY (sticky)
           ========================================================= -->
      <aside class="min-w-0 lg:sticky lg:top-24 order-first lg:order-none"aria-label="{{ __('site.booking.summary') }}">
        <details class="lg:hidden card mb-2 group" id="m-summary-toggle">
          <summary class="list-none flex items-center justify-between p-4 cursor-pointer">
            <span class="font-bold">{{ __('site.booking.summary') }}</span>
            <span class="flex items-center gap-2 font-display font-bold text-ocean-800 tabular"><span id="m-total"></span><i data-icon="chevron-down" class="w-4 h-4 transition group-open:rotate-180"></i></span>
          </summary>
          <div id="summary-mobile" class="border-t border-line"></div>
        </details>
        <div class="hidden lg:flex flex-col card pass overflow-hidden summary-card" style="--perf-bg:#F5F8FB" id="summary"></div>
      </aside>
    </div>
  @endif
  </main>
@endsection

{{-- Date-of-birth picker that shows dd/mm/yyyy in every browser (booking.js) --}}
@push('head')
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.css">
  <style>
    /* Year dropdown that replaces flatpickr's number box (booking.js yearSelect): same look as the month dropdown,
       big enough to tap on phones */
    .flatpickr-months .flatpickr-month { height: 48px; }
    .flatpickr-months .flatpickr-prev-month, .flatpickr-months .flatpickr-next-month { top: 7px; }
    .flatpickr-current-month { display: flex; align-items: center; justify-content: center; gap: .25rem; height: 100%; padding: 0; }
    .flatpickr-current-month .flatpickr-monthDropdown-months,
    .flatpickr-current-month .flatpickr-yearSelect {
      appearance: auto; font: inherit; font-weight: 600; font-size: 1rem; color: inherit; background: transparent;
      border: 1px solid #D9E2EC; border-radius: .5rem; padding: .25rem .4rem; min-height: 36px; cursor: pointer; margin: 0;
    }
    .flatpickr-current-month .flatpickr-yearSelect { direction: ltr; }
    /* Step 49: whatever the browser scrolls to (a focused field, a traveller tab) stops below the sticky header
       (72px), so "Adult 1" and its "Primary guest" badge are never cut off on phones */
    html { scroll-padding-top: 88px; }
  </style>
@endpush

@push('scripts')
  @unless ($paused)
  <script src="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/l10n/ar.min.js"></script>
  @include('partials.phone-widget')
  <script src="@asset('assets/js/pages/booking.js')"></script>
  @endunless
@endpush
