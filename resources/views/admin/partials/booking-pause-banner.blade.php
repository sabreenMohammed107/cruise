{{-- Every admin page while bookings are paused (App\Support\BookingPause): nobody forgets to open them again.
     Admins and supervisors get the "Resume bookings" button; sellers only see the warning. --}}
@use('App\Support\BookingPause')
@if ($pause = BookingPause::since())
  @php($bp = fn (string $k, array $r = []) => __("admin_booking_pause.$k", $r))
  <div class="mb-5 rounded-2xl border-2 border-[#C42F2F]/60 bg-[#FDF0F0] p-4 sm:p-5 text-[#8E1F1F] flex flex-wrap items-center gap-4" role="alert" id="booking-pause-banner">
    <span class="grid place-items-center w-10 h-10 rounded-xl bg-white text-[#C42F2F] shrink-0"><i data-icon="alert" class="w-5 h-5"></i></span>
    <div class="min-w-0 flex-1 basis-[24rem]">
      <p class="font-display font-bold text-lg">{{ $bp('banner_title') }}</p>
      <p class="text-sm mt-0.5">{{ $bp('banner_text') }}</p>
      @if ($pause['at'])
        <p class="text-xs mt-1 opacity-80">{{ $bp('banner_since', ['time' => $pause['at']->format('j M Y, H:i')]) }}@if ($pause['by']) {{ $bp('banner_by', ['name' => $pause['by']]) }}@endif</p>
      @endif
    </div>
    @can('manage-content')
      <form method="POST" action="{{ route('admin.booking-pause.update') }}" class="shrink-0">
        @csrf @method('PUT')
        <input type="hidden" name="paused" value="0">
        <button class="btn btn-primary btn-sm">{{ $bp('resume') }}</button>
      </form>
    @endcan
  </div>
@endif
