{{-- Plain links to the upcoming sailings (App\Support\Seo::sailingLinks), inside the box the page script fills with
     cards (catalog.js #results, home.js #featured-grid). Search engines and visitors without scripts get the links; the
     script replaces them with the full cards. --}}
@foreach ($links as $link)
  <a href="{{ $link['url'] }}" class="card block p-5 hover:border-ocean-200">
    <span class="block font-display font-semibold text-lg text-ink">{{ $link['name'] }}</span>
    <span class="block text-sm text-muted mt-1">{{ $link['date'] }} · {{ $link['nights'] }}</span>
    @if ($link['from'])
      <span class="block text-sm font-bold text-ocean-700 mt-2">{{ __('pages.cruise.seo_price', ['price' => $link['from']]) }}</span>
    @endif
  </a>
@endforeach
