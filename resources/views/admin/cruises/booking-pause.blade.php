{{-- Cruises list: "Pause All Cruise Bookings (B2C & B2B Price Update Mode)" (Admin\BookingPauseController,
     App\Support\BookingPause). Admins and supervisors (manage-content): the whole cruises section is theirs. --}}
@use('App\Support\BookingPause')
@php
  $paused = BookingPause::active();
  $bp = fn (string $k, array $r = []) => __("admin_booking_pause.$k", $r);
@endphp
<form method="POST" action="{{ route('admin.booking-pause.update') }}" id="booking-pause"
      class="card p-5 mt-5 flex flex-wrap items-start justify-between gap-4 {{ $paused ? 'border-2 !border-[#C42F2F]/60 bg-[#FDF0F0]' : '' }}">
  @csrf @method('PUT')
  <input type="hidden" name="paused" value="0">
  <label class="flex items-start gap-3 cursor-pointer min-w-0 flex-1 basis-[28rem]">
    <input type="checkbox" name="paused" value="1" class="check mt-1" @checked($paused)>
    <span class="min-w-0">
      <span class="flex flex-wrap items-center gap-2 font-display font-semibold text-lg">
        {{ $bp('label') }}
        <span class="tag {{ $paused ? 'tag-sun' : 'tag-lagoon' }}">{{ $bp($paused ? 'state_on' : 'state_off') }}</span>
      </span>
      <span class="block text-sm text-muted mt-1 max-w-[75ch]">{{ $bp('help') }}</span>
    </span>
  </label>
  <button class="btn btn-sm {{ $paused ? 'btn-outline' : 'btn-primary' }} shrink-0">{{ $bp('save') }}</button>
</form>
