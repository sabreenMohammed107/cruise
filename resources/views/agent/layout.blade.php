{{-- Agent portal (/agent): a dashboard of its own, like the admin panel (layouts/admin): top bar, sidebar, no site
     header or footer. The site's CSS and core.js (icons, drawer, language switch). Words: lang/{en,ar}/agent.php.
     Pages: agent/dashboard, agent/bookings/index, agent/bookings/show, agent/reports, agent/documents
     (App\Http\Controllers\Agent\*), each in @section('agent'); scripts in @push('scripts'). --}}
@php
  $agent = auth('web')->user();
  $menu = [
      ['route' => 'agent.dashboard', 'active' => request()->routeIs('agent.dashboard'), 'icon' => 'home', 'label' => __('agent.nav.dashboard')],
      ['route' => 'agent.bookings', 'active' => request()->routeIs('agent.bookings*'), 'icon' => 'ticket', 'label' => __('agent.nav.bookings')],
      ['route' => 'agent.reports', 'active' => request()->routeIs('agent.reports'), 'icon' => 'chart', 'label' => __('agent.nav.reports')],
      ['route' => 'agent.documents', 'active' => request()->routeIs('agent.documents'), 'icon' => 'file', 'label' => __('agent.nav.documents')],
  ];
  $initials = mb_strtoupper(mb_substr($agent->company_name ?: ($agent->first_name ?: $agent->name), 0, 1).mb_substr($agent->company_name ? '' : ($agent->last_name ?? ''), 0, 1));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="robots" content="noindex,nofollow">
  <title>@yield('title', __('agent.portal'))</title>
  @include('partials.favicon')
  @include('partials.fonts')
  <style>{!! \App\Support\Asset::inlineCss('assets/css/site.css') !!}</style>
  <style>{!! \App\Support\Asset::inlineCss('assets/css/theme.css') !!}</style>
</head>
<body class="min-h-screen flex flex-col bg-page" data-agent-portal>
  <header class="sticky top-0 z-50 bg-white/95 backdrop-blur border-b border-line">
    <div class="max-w-[1440px] mx-auto px-4 sm:px-6 h-[64px] flex items-center gap-3">
      <button class="lg:hidden icon-btn" data-drawer-open="agent-drawer" aria-label="{{ __('agent.nav.open_menu') }}"><i data-icon="menu" class="w-5 h-5"></i></button>
      @include('partials.logo')
      <span class="tag tag-ocean hidden sm:inline-flex">{{ __('agent.portal') }}</span>
      <div class="ms-auto flex items-center gap-2">
        {{-- Booking is on the website, at the agent's rates --}}
        <a href="{{ route('cruises.index') }}" class="btn btn-primary btn-sm" data-book-cruise><i data-icon="ship" class="w-4 h-4"></i> <span class="hidden sm:inline">{{ __('agent.nav.book') }}</span></a>
        <button class="btn btn-ghost btn-sm" data-dir-toggle title="عربي / English">@bi('site.nav.switch_language')</button>
        <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">@csrf<button class="btn btn-outline btn-sm"><i data-icon="logout" class="w-4 h-4 rtl:rotate-180"></i> {{ __('agent.nav.sign_out') }}</button></form>
      </div>
    </div>
  </header>

  <div class="max-w-[1440px] w-full mx-auto px-4 sm:px-6 py-6 grid lg:grid-cols-[250px_minmax(0,1fr)] gap-6 items-start flex-1">
    <aside class="hidden lg:block sticky top-[88px]" aria-label="{{ __('agent.nav.label') }}">
      @include('agent.partials.sidebar')
    </aside>

    <main class="min-w-0">
      @if (session('status'))
        <p class="mb-5 rounded-2xl border border-ocean-100 bg-ocean-50 p-4 text-sm font-semibold text-ocean-800" role="status">{{ session('status') }}</p>
      @endif
      @if ($errors->any())
        <div class="mb-5 rounded-2xl border border-[#F3C2C2] bg-[#FDECEC] p-4 text-sm font-semibold text-[#C42F2F]" role="alert">
          @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
      @endif
      @yield('agent')
    </main>
  </div>

  <div class="drawer" id="agent-drawer" aria-hidden="true">
    <div class="drawer-backdrop" data-drawer-close></div>
    <aside class="drawer-panel p-4 overflow-y-auto" role="dialog" aria-label="{{ __('agent.nav.label') }}">
      <div class="flex justify-end mb-2"><button class="icon-btn" data-drawer-close aria-label="{{ __('agent.nav.close_menu') }}"><i data-icon="x" class="w-5 h-5"></i></button></div>
      @include('agent.partials.sidebar')
      <form method="POST" action="{{ route('logout') }}" class="mt-3">@csrf<button class="btn btn-outline btn-sm w-full"><i data-icon="logout" class="w-4 h-4 rtl:rotate-180"></i> {{ __('agent.nav.sign_out') }}</button></form>
    </aside>
  </div>

  <script>window.SC_DATA = {!! json_encode(app(\App\Support\ScDataPresenter::class)->minimal($agent), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!};</script>
  <script src="@asset('assets/js/core.js')"></script>
  @stack('scripts')
</body>
</html>
