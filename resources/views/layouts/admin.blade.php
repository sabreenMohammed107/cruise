{{-- Admin layout: the dashboard.html sidebar pattern, with the site's theme. --}}
@php
  // Signed in on the admin guard (routes use auth:admin), independent of the website sign-in
  $user = auth('admin')->user();
  $menu = \App\Admin\Menu::build();
@endphp
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="robots" content="noindex">
  <title>@yield('title') | Safer Cruise admin</title>
  @include('partials.favicon')
  @include('partials.fonts')
  @include('partials.tailwind')
  <link rel="stylesheet" href="@asset('assets/css/theme.css')">
  <style>
    /* Sidebar menu: visible thin scrollbar so it's clear the list scrolls */
    .admin-scroll { scrollbar-width: thin; scrollbar-color: #B9CBDD transparent; }
    .admin-scroll::-webkit-scrollbar { width: 6px; }
    .admin-scroll::-webkit-scrollbar-thumb { background: #B9CBDD; border-radius: 999px; }
    .admin-scroll::-webkit-scrollbar-track { background: transparent; }
    /* Collapsible menu groups (admin.partials.nav) */
    .admin-group > summary::-webkit-details-marker { display: none; }
    .admin-group[open] > summary .admin-arrow { transform: rotate(90deg); }
    [dir="rtl"] .admin-group:not([open]) > summary .admin-arrow { transform: rotate(180deg); }
    /* Notifications dropdown: full width under the top bar on phones, under the bell from 640px */
    #admin-notifications .dropdown-panel { position: fixed; left: 1rem; right: 1rem; top: 72px; padding: 0; }
    @media (min-width: 640px) {
      #admin-notifications .dropdown-panel { position: absolute; left: auto; right: 0; top: 100%; margin-top: .5rem; width: 24rem; }
    }
  </style>
</head>
<body class="min-h-screen flex flex-col">
  <header class="sticky top-0 z-50 bg-white/95 backdrop-blur border-b border-line">
    <div class="max-w-[1440px] mx-auto px-4 sm:px-6 h-[64px] flex items-center gap-4">
      @include('partials.logo')
      <span class="tag tag-ocean">Admin</span>
      <div class="ms-auto flex items-center gap-2">
        <a href="{{ route('home') }}" target="_blank" class="hidden sm:inline-flex btn btn-ghost btn-sm"><i data-icon="external" class="w-4 h-4"></i> View site</a>
        {{-- Notifications: new bookings and bookings assigned to me (Admin\NotificationController, assets/js/admin-notifications.js) --}}
        @php($unread = $user->unreadNotifications()->count())
        <div class="relative" data-dropdown id="admin-notifications" data-url="{{ route('admin.notifications.index') }}" data-user="{{ $user->id }}">
          <button type="button" class="icon-btn relative" data-dropdown-trigger aria-expanded="false" aria-haspopup="true" aria-label="Notifications">
            <i data-icon="bell" class="w-5 h-5"></i>
            <span data-notif-badge class="absolute -top-1.5 -right-1.5min-w-[20px] h-5 px-1 rounded-full bg-red-600 text-white text-[11px] font-bold leading-5 text-center {{ $unread ? '' : 'hidden' }}">{{ $unread > 99 ? '99+' : $unread }}</span>
          </button>
          <div class="dropdown-panel overflow-hidden" role="menu" aria-label="Notifications">
            <div class="flex items-center justify-between gap-3 px-4 py-3 border-b border-line">
              <span class="font-display font-semibold text-sm">Notifications</span>
              <button type="button" data-notif-read-all class="text-xs font-semibold text-ocean-600 hover:text-ocean-700 disabled:opacity-40 disabled:cursor-default" {{ $unread ? '' : 'disabled' }}>Mark all as read</button>
            </div>
            <ul data-notif-list class="max-h-[60vh] overflow-y-auto overscroll-contain admin-scroll divide-y divide-line"></ul>
            <p data-notif-empty class="px-4 py-8 text-center text-sm text-muted">Loading…</p>
            <a href="{{ route('admin.notifications.history') }}" class="block px-4 py-2.5 border-t border-line text-center text-sm font-semibold text-ocean-600 hover:bg-ocean-50">View all notifications</a>
          </div>
        </div>
        <span class="hidden md:inline text-sm text-muted">{{ $user->name }}</span>
        <form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="btn btn-outline btn-sm"><i data-icon="logout" class="w-4 h-4"></i> Sign out</button></form>
        <button class="lg:hidden icon-btn" data-drawer-open="admin-drawer" aria-label="Open menu"><i data-icon="menu" class="w-5 h-5"></i></button>
      </div>
    </div>
  </header>

  <div class="max-w-[1440px] w-full mx-auto px-4 sm:px-6 py-6 grid lg:grid-cols-[240px_1fr] gap-6 items-start flex-1">
    <aside class="hidden lg:block sticky top-[88px] card p-2 max-h-[calc(100vh-110px)] overflow-y-auto overscroll-contain admin-scroll" aria-label="Admin" id="admin-sidebar">
      @include('admin.partials.nav', ['menu' => $menu])
    </aside>

    <main class="min-w-0">
      {{-- Bookings paused (Admin → Cruises, App\Support\BookingPause): on every page until someone resumes them --}}
      @include('admin.partials.booking-pause-banner')
      @include('admin.partials.flash')
      @yield('content')
    </main>
  </div>

  <div class="drawer" id="admin-drawer" aria-hidden="true">
    <div class="drawer-backdrop" data-drawer-close></div>
    <aside class="drawer-panel p-4 overflow-y-auto" role="dialog" aria-label="Admin menu">
      <div class="flex justify-end mb-2"><button class="icon-btn" data-drawer-close aria-label="Close menu"><i data-icon="x" class="w-5 h-5"></i></button></div>
      @include('admin.partials.nav', ['menu' => $menu])
    </aside>
  </div>

  <script>window.SC_DATA = @json(app(\App\Support\ScDataPresenter::class)->minimal($user));</script>
  <script src="@asset('assets/js/core.js')"></script>
  <script src="@asset('assets/js/admin-notifications.js')"></script>
  <script>
    // Keep the current page's menu link in view when the sidebar is taller than the screen
    (() => {
      const bar = document.getElementById('admin-sidebar'), active = bar && bar.querySelector('[aria-current="page"]');
      if (!active) return;
      const top = active.getBoundingClientRect().top - bar.getBoundingClientRect().top + bar.scrollTop;
      if (top + active.offsetHeight > bar.clientHeight) bar.scrollTop = top - bar.clientHeight / 2;
    })();
  </script>
  @stack('scripts')
</body>
</html>
