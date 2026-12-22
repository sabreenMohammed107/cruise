{{-- The bookings by stage as one bar of parts (AgentStatement::stages()), with a legend that names each part and gives
     its count and share, so nothing is told by colour alone. Same colours as Admin → Analytics' payment stages.
     $stages: stage => count. Each part links to that tab of the bookings list. --}}
@php
  $colors = ['confirmed' => '#12805C', 'part_paid' => '#D9822B', 'new' => '#B42318', 'cancelled' => '#8C99A8'];
  $sum = array_sum($stages);
@endphp
<div data-stage-bar>
  <div class="flex h-4 rounded-full overflow-hidden bg-[#F1F5F9] gap-[2px]" role="img"
       aria-label="{{ collect($colors)->keys()->map(fn ($s) => __('agent.stages.'.$s).': '.($stages[$s] ?? 0))->implode(', ') }}">
    @foreach ($colors as $stage => $color)
      @if (($stages[$stage] ?? 0) > 0)
        <a href="{{ route('agent.bookings', ['stage' => $stage]) }}" class="block h-full hover:opacity-80" style="width: {{ round($stages[$stage] / $sum * 100, 2) }}%; background: {{ $color }}"
           title="{{ __('agent.stages.'.$stage) }}: {{ $stages[$stage] }}"></a>
      @endif
    @endforeach
  </div>
  <ul class="mt-4 grid gap-3 text-sm">
    @foreach ($colors as $stage => $color)
      @php $n = $stages[$stage] ?? 0; @endphp
      <li>
        <a href="{{ route('agent.bookings', ['stage' => $stage]) }}" class="flex items-center gap-2 rounded-xl p-2 -m-2 hover:bg-ocean-50">
          <i class="inline-block w-2.5 h-2.5 rounded-sm shrink-0" style="background: {{ $color }}"></i>
          <span class="min-w-0 flex-1 truncate">{{ __('agent.stages.'.$stage) }}</span>
          <span class="font-bold tabular" data-stage-count="{{ $stage }}">{{ $n }}</span>
          <span class="text-xs text-muted tabular w-10 text-end">{{ $sum ? round($n / $sum * 100).'%' : '—' }}</span>
        </a>
      </li>
    @endforeach
  </ul>
</div>
