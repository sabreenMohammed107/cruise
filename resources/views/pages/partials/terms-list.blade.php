{{-- A list of terms (App\Support\Terms): an item is a string, or [text, items] with a nested list. Same markup as
     termsList() in core.js (the pop-up). ps-* (logical padding) puts the bullets on the right in Arabic. --}}
<ul class="mt-3 grid gap-2 list-disc ps-5 marker:text-ocean-400">
  @foreach ($items as $item)
    @if (is_array($item))
      <li>{{ $item['text'] }}
        <ul class="mt-2 grid gap-1.5 list-[circle] ps-5">
          @foreach ($item['items'] as $sub)<li>{{ $sub }}</li>@endforeach
        </ul>
      </li>
    @else
      <li>{{ $item }}</li>
    @endif
  @endforeach
</ul>
