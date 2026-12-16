{{-- One language's design of the homepage hero (step 64): wide photo for computers + portrait photo for phones.
     $lang = 'ar' (image_path / image_mobile_path: also the fallback of English pages) or 'en' (image_path_en /
     image_mobile_path_en). Words: lang/{en,ar}/admin_hero.php. --}}
@php
  $h = fn (string $k) => __('admin_hero.'.$k);
  $isAr = $lang === 'ar';
  [$wideField, $portraitField] = $isAr ? ['image', 'image_mobile'] : ['image_en', 'image_mobile_en'];
  [$wideColumn, $portraitColumn] = $isAr ? ['image_path', 'image_mobile_path'] : ['image_path_en', 'image_mobile_path_en'];
  $hasWide = $section->upload($wideColumn) !== null;
  $hasPortrait = $section->upload($portraitColumn) !== null;
  // Previews show what pages in this language show now; a faded preview = the Arabic design standing in
  $widePreview = $section->imageUrl($lang);
  $portraitPath = $section->mobileImagePath($lang);
  $portraitPreview = $portraitPath ? asset($portraitPath) : null;
  $wideFallback = ! $isAr && ! $hasWide;
  $portraitFallback = ! $isAr && ! $hasPortrait && $portraitPreview;
  $fileInput = 'text-sm file:me-3 file:rounded-full file:border-0 file:bg-ocean-50 file:px-3 file:py-1.5 file:font-semibold file:text-ocean-700';
  $id = fn (string $field) => 'f-'.str_replace('_', '-', $field);
@endphp

<fieldset class="mt-8 pt-6 border-t border-line" id="hero-design-{{ $lang }}">
  <legend class="font-display font-semibold text-lg">{{ $h($lang.'_title') }}</legend>
  <p class="text-sm text-muted mt-1">{{ $h($lang.'_help') }}</p>

  {{-- Wide design --}}
  <h3 class="font-semibold mt-5">{{ $h('wide') }}</h3>
  <div class="mt-3 grid md:grid-cols-[280px_1fr] gap-5 items-start">
    <div class="aspect-[16/10] rounded-2xl overflow-hidden bg-ocean-50 relative">
      @if ($widePreview)<img src="{{ $widePreview }}" alt="" class="w-full h-full object-cover {{ $wideFallback ? 'opacity-50' : '' }}">@endif
      @if ($wideFallback)
        <span class="absolute top-2 start-2 rounded-full bg-white/90 px-2 py-0.5 text-[11px] font-bold text-ink">{{ $h('fallback_badge') }}</span>
      @endif
    </div>
    <div class="grid gap-4">
      <p class="text-sm font-bold">
        @if ($hasWide)
          <span class="text-[#12805C]">{{ $h($lang.'_wide_in_use') }}</span>
        @else
          <span class="text-muted">{{ $h($isAr ? 'ar_wide_default' : 'en_wide_empty') }}</span>
        @endif
      </p>
      <div>
        <label class="label" for="{{ $id($wideField) }}">{{ $h('upload_wide') }}</label>
        <input id="{{ $id($wideField) }}" type="file" name="{{ $wideField }}" accept="image/jpeg,image/png,image/webp" class="{{ $fileInput }}">
        @if ($e = $errors->first($wideField))
          <p class="err show">{{ $e }}</p>
        @else
          <p class="text-xs text-muted mt-1.5">{{ $h('hint_wide') }} {{ $h('calm_side_'.$lang) }}</p>
        @endif
      </div>
      @if ($hasWide)
        <label class="flex items-center gap-3 cursor-pointer">
          <input type="checkbox" name="remove_{{ $wideField }}" value="1" class="check">
          <span class="font-semibold">{{ $h('remove_'.$lang.'_wide') }}</span>
        </label>
      @endif
    </div>
  </div>

  {{-- Portrait design (phones, portrait tablets) --}}
  <h3 class="font-semibold mt-6">{{ $h('portrait') }}</h3>
  <p class="text-sm text-muted mt-1">{{ $h('portrait_help') }}</p>
  <div class="mt-3 grid md:grid-cols-[280px_1fr] gap-5 items-start">
    <div class="w-36 aspect-[9/16] rounded-2xl overflow-hidden bg-ocean-50 relative">
      @if ($portraitPreview)<img src="{{ $portraitPreview }}" alt="" class="w-full h-full object-cover {{ $portraitFallback ? 'opacity-50' : '' }}">@endif
      {{-- Where the headline and the search card sit on a phone --}}
      <span class="absolute inset-x-0 top-0 h-[58%] border-b border-dashed border-white/80 bg-ocean-900/20 text-[10px] text-white font-bold p-1">{{ $h('zone_headline') }}</span>
      <span class="absolute inset-x-0 bottom-0 h-[8%] border-t border-dashed border-white/80 bg-ocean-900/20 text-[10px] text-white font-bold p-1">{{ $h('zone_search') }}</span>
    </div>
    <div class="grid gap-4">
      <p class="text-sm font-bold">
        @if ($hasPortrait)
          <span class="text-[#12805C]">{{ $h($lang.'_portrait_in_use') }}</span>
        @elseif ($isAr)
          <span class="text-muted">{{ $h('ar_portrait_empty') }}</span>
        @else
          <span class="text-muted">{{ $h($section->upload('image_path_en') ? 'en_portrait_empty_wide' : 'en_portrait_empty_ar') }}</span>
        @endif
      </p>
      <div>
        <label class="label" for="{{ $id($portraitField) }}">{{ $h('upload_portrait') }}</label>
        <input id="{{ $id($portraitField) }}" type="file" name="{{ $portraitField }}" accept="image/jpeg,image/png,image/webp" class="{{ $fileInput }}">
        @if ($e = $errors->first($portraitField))
          <p class="err show">{{ $e }}</p>
        @else
          <p class="text-xs text-muted mt-1.5">{{ $h('hint_portrait') }}</p>
        @endif
      </div>
      <ul class="text-xs text-muted list-disc ps-5 grid gap-1">
        @foreach (__('admin_hero.tips') as $tip)
          <li>{{ $tip }}</li>
        @endforeach
      </ul>
      @if ($hasPortrait)
        <label class="flex items-center gap-3 cursor-pointer">
          <input type="checkbox" name="remove_{{ $portraitField }}" value="1" class="check">
          <span class="font-semibold">{{ $h('remove_'.$lang.'_portrait') }}</span>
        </label>
      @endif
    </div>
  </div>
</fieldset>
