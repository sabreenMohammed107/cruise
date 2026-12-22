{{-- Where a booking stands (Booking::stage()) as a tag: $booking --}}
@php
  $stage = $booking->stage();
  $class = match ($stage) {
      'confirmed' => 'tag-lagoon',
      'cancelled' => 'bg-[#FDECEC] text-[#C42F2F]',
      default => 'tag-sun',
  };
@endphp
<span class="tag {{ $class }} whitespace-nowrap" data-stage="{{ $stage }}">{{ __('agent.stages.'.$stage) }}</span>
