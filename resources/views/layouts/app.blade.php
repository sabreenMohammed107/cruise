<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Safer Cruise')</title>
  @include('partials.favicon')
  @hasSection('description')
  <meta name="description" content="@yield('description')">
  @endif
  {{-- Search engines and link previews (App\Support\Seo, SEO_AUDIT_REPORT.md). Pages may set: robots (e.g. noindex for
       booking / sign-in pages), canonical (a full URL), og_title, og_image. The canonical drops ?sailing=, ?lang=… --}}
  @php($seoUrl = \App\Support\Seo::canonical(html_entity_decode(trim($__env->yieldContent('canonical'))) ?: null))
  @hasSection('robots')
  <meta name="robots" content="@yield('robots')">
  @else
  <link rel="canonical" href="{{ $seoUrl }}">
  @endif
  @php($seoImage = html_entity_decode(trim($__env->yieldContent('og_image'))) ?: \App\Support\Seo::defaultImage())
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="Safer Cruise">
  <meta property="og:locale" content="{{ \App\Support\Seo::ogLocale() }}">
  <meta property="og:locale:alternate" content="{{ \App\Support\Seo::ogLocale(app()->getLocale() === 'ar' ? 'en' : 'ar') }}">
  <meta property="og:title" content="{!! $__env->yieldContent('og_title') ?: $__env->yieldContent('title', 'Safer Cruise') !!}">
  @hasSection('description')
  <meta property="og:description" content="@yield('description')">
  @endif
  <meta property="og:url" content="{{ $seoUrl }}">
  @if ($seoImage)
  <meta property="og:image" content="{{ $seoImage }}">
  @endif
  <meta name="twitter:card" content="{{ $seoImage ? 'summary_large_image' : 'summary' }}">
  @stack('head')
  @include('partials.fonts')
  {{-- Tailwind built ahead of time (npm run build:css → assets/css/site.css; tailwind.site.config.cjs), not the Play
       CDN: the CDN is a 126 KB script that makes the CSS in the browser before anything can be drawn. The admin
       pages still use the CDN (partials.tailwind).
       Both stylesheets are inside the page (about 15 KB once compressed) rather than linked: a linked stylesheet holds
       up the first paint until it arrives, and the live server takes about a second to start sending each file. --}}
  <style>{!! \App\Support\Asset::inlineCss('assets/css/site.css') !!}</style>
  <style>{!! \App\Support\Asset::inlineCss('assets/css/theme.css') !!}</style>
</head>
<body class="min-h-screen flex flex-col @yield('body_class')">

  {{-- Signed-in agents see agent prices everywhere (App\Services\AgentPricing, via SC_DATA) --}}
  @if (auth('web')->user()?->isAgent())
    <p class="bg-[#E8F6EF] text-[#12805C] text-center text-sm font-semibold px-4 py-2" data-agent-bar>{{ __('site.booking.agent_bar') }}</p>
  @endif

  @include('partials.header', ['active' => trim($__env->yieldContent('nav'))])

  @if (session('status'))
    <div class="max-w-site w-full mx-auto px-4 sm:px-6 pt-4">
      <p class="rounded-2xl border border-ocean-100 bg-ocean-50 p-4 text-sm font-semibold text-ocean-800" role="status">{{ session('status') }}</p>
    </div>
  @endif

  @yield('content')

  @include('partials.footer')
  @include('partials.assistant-widget')
  {{-- Step 48: flash promo code pop-up + gift button, when one runs now for this visitor (FlashOfferService) --}}
  @include('partials.flash-offer')

  <!-- Data for the template scripts, built from the database (App\Support\ScDataPresenter) -->
  {{-- Arabic as UTF-8 (not \uXXXX escapes): the Arabic pages were 2.5× the size of the English ones. JSON_HEX_TAG
       etc. keep "</script>" in a text from closing the tag. --}}
  <script>window.SC_DATA = {!! json_encode($scData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!};</script>
  <script src="@asset('assets/js/core.js')"></script>
  @if (! empty($flashOffer))
  <script src="@asset('assets/js/flash-offer.js')"></script>
  @endif
  @stack('scripts')
</body>
</html>
