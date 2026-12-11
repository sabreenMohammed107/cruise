{{-- Cruises list, "Bookings" column (CruiseResource): bookings paused for this cruise or open, and a one-click
     Pause / Resume (Admin\BookingPauseController::cruise). While the whole site is paused that is said too. --}}
@use('App\Support\BookingPause')
@php
  $bp = fn (string $k, array $r = []) => __("admin_booking_pause.$k", $r);
  $paused = (bool) $value;
@endphp
<div class="flex flex-col items-start gap-1.5 min-w-[7rem]">
  <span class="tag {{ $paused ? 'tag-sun' : 'tag-lagoon' }} whitespace-nowrap" data-cruise-booking="{{ $paused ? 'paused' : 'open' }}">
    {{ $bp($paused ? 'cruise_badge_paused' : 'cruise_badge_open') }}
  </span>
  @if (BookingPause::active())
    <span class="text-xs text-[#8E1F1F]">{{ $bp('cruise_all_paused') }}</span>
  @endif
  <form method="POST" action="{{ route('admin.cruises.booking-pause', $record) }}">
    @csrf @method('PATCH')
    <input type="hidden" name="paused" value="{{ $paused ? 0 : 1 }}">
    <button class="btn btn-sm {{ $paused ? 'btn-primary' : 'btn-outline' }} !py-1">{{ $bp($paused ? 'cruise_resume' : 'cruise_pause') }}</button>
  </form>
</div>
