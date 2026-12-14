{{-- Ported from logo() in legacy-html/assets/js/core.js. Words: lang/{en,ar}/site.php → brand ("SaferCruise / by
     safer.travel", Arabic "سافر كروز / من سافر ترافيل"). English is one word in two colours; Arabic has a space
     between the two. The row follows the page direction: the ship is first (left in English, right in Arabic). --}}
@php($light = $light ?? false)
@php($ar = app()->getLocale() === 'ar')
<a href="{{ route('home') }}" class="flex items-center gap-2.5 shrink-0" aria-label="{{ __('site.nav.logo') }}">
  <span class="grid place-items-center w-10 h-10 rounded-xl {{ $light ? 'bg-white text-ocean-700' : 'bg-ocean-600 text-white' }}"><i data-icon="ship" class="w-6 h-6"></i></span>
  <span class="leading-none">
    <span class="whitespace-nowrap"><span class="font-display font-bold text-[1.15rem] {{ $light ? 'text-white' : 'text-ocean-800' }}">{{ __('site.brand.first') }}</span>{{ $ar ? ' ' : '' }}<span class="font-display font-bold text-[1.15rem] {{ $light ? 'text-lagoon-400' : 'text-lagoon-600' }}">{{ __('site.brand.second') }}</span></span>
    <span class="block whitespace-nowrap text-[11px] font-semibold {{ $ar ? 'mt-1.5' : 'mt-1' }} {{ $light ? 'text-ocean-200' : 'text-muted' }}">{{ __('site.brand.tagline') }}</span>
  </span>
</a>
