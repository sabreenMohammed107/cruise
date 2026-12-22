{{-- The agent portal's menu (agent/layout: the sidebar, and the drawer on phones): $menu, $agent, $initials --}}
<div class="card p-4 flex items-center gap-3">
  <span class="grid place-items-center w-11 h-11 shrink-0 rounded-full bg-ocean-600 text-white font-display font-bold">{{ $initials }}</span>
  <div class="min-w-0">
    <p class="font-bold truncate">{{ $agent->company_name ?: $agent->name }}</p>
    <p class="text-xs text-muted truncate">{{ $agent->company_name ? $agent->name : $agent->email }}</p>
  </div>
</div>
<nav class="card p-2 mt-3 grid gap-1">
  @foreach ($menu as $item)
    <a href="{{ route($item['route']) }}" class="side-link {{ $item['active'] ? 'is-active' : '' }}" @if ($item['active']) aria-current="page" @endif>
      <i data-icon="{{ $item['icon'] }}" class="w-5 h-5"></i> {{ $item['label'] }}
    </a>
  @endforeach
  <div class="border-t border-line my-1"></div>
  <a href="{{ route('cruises.index') }}" class="side-link"><i data-icon="search" class="w-5 h-5"></i> {{ __('agent.nav.browse') }}</a>
  <a href="{{ route('account') }}#profile" class="side-link"><i data-icon="user" class="w-5 h-5"></i> {{ __('agent.nav.account') }}</a>
</nav>
