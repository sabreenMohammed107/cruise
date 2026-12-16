@extends('layouts.admin')
@use('App\Enums\AgentRequestStatus')
@use('App\Support\Format')

{{-- Agent requests (Admin\AgentRequestController::index). Step 66: search, country and sort in the address, kept by
     the status tabs and the pages. Words: lang/{en,ar}/admin_agent_requests.php. --}}
@php
  $t = fn (string $k, array $r = []) => __("admin_agent_requests.$k", $r);
  // The status tabs keep the search, country and sort (not the page: a tab starts at page 1)
  $keep = array_filter(['q' => $filters['q'], 'country' => $filters['country'], 'sort' => $filters['sort'] === 'newest' ? null : $filters['sort']], fn ($v) => $v !== null && $v !== '');
@endphp

@section('title', $t('title'))

@section('content')
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display font-bold text-2xl sm:text-3xl">{{ $t('title') }}</h1>
      <p class="text-muted mt-1">{{ $t('intro') }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="{{ route('agents') }}" target="_blank" class="btn btn-outline btn-sm"><i data-icon="external" class="w-4 h-4"></i> {{ $t('view_page') }}</a>
      <a href="{{ route('admin.pages.index') }}#page-agents" class="btn btn-outline btn-sm"><i data-icon="edit" class="w-4 h-4"></i> {{ $t('edit_texts') }}</a>
    </div>
  </div>

  {{-- Status tabs, with how many applications (matching the search) are in each --}}
  <nav class="mt-5 flex flex-wrap gap-2" aria-label="{{ $t('tabs_label') }}">
    <a href="{{ route('admin.agent-requests.index', $keep) }}" class="btn btn-sm {{ $status ? 'btn-ghost' : 'btn-primary' }}" @unless ($status) aria-current="page" @endunless>{{ $t('all') }} ({{ $counts->sum() }})</a>
    @foreach (AgentRequestStatus::cases() as $case)
      <a href="{{ route('admin.agent-requests.index', ['status' => $case->value] + $keep) }}" class="btn btn-sm {{ $status === $case ? 'btn-primary' : 'btn-ghost' }}" @if ($status === $case) aria-current="page" @endif>
        {{ Format::badge($case)[1] }} ({{ $counts[$case->value] ?? 0 }})
      </a>
    @endforeach
  </nav>

  {{-- Search + country + sort (GET, so the address keeps them and the pages links carry them) --}}
  <form method="GET" action="{{ route('admin.agent-requests.index') }}" class="card p-4 mt-4 flex flex-wrap items-end gap-3" role="search" aria-label="{{ $t('filters.label') }}"
        onsubmit="[...this.elements].forEach((f) => { if (f.name && (f.value === '' || (f.name === 'sort' && f.value === 'newest'))) f.disabled = true; })">
    {{-- Empty fields (and the default sort) are left out of the address --}}
    @if ($status)
      <input type="hidden" name="status" value="{{ $status->value }}">
    @endif
    <div class="w-full sm:flex-1 sm:min-w-[16rem]">
      <label for="agent-q" class="label">{{ $t('filters.search') }}</label>
      <div class="relative">
        <i data-icon="search" class="w-4 h-4 text-muted absolute top-1/2 -translate-y-1/2 start-3 pointer-events-none"></i>
        <input id="agent-q" type="search" name="q" value="{{ $filters['q'] }}" class="field !py-2 !ps-9" placeholder="{{ $t('filters.search_placeholder') }}" autocomplete="off" @if ($filtered) autofocus @endif>
      </div>
    </div>
    <div>
      <label for="agent-country" class="label">{{ $t('filters.country') }}</label>
      <select id="agent-country" name="country" class="field !py-2 !w-auto" onchange="this.form.requestSubmit()">
        <option value="">{{ $t('filters.any_country') }}</option>
        @foreach ($countries as $code => $name)
          <option value="{{ $code }}" @selected($filters['country'] === $code)>{{ $name }}</option>
        @endforeach
        {{-- A country in the address that no application has (any more) stays shown, so the filter is visible --}}
        @if ($filters['country'] !== '' && ! isset($countries[$filters['country']]))
          <option value="{{ $filters['country'] }}" selected>{{ \App\Support\Countries::name($filters['country'], 'en') }}</option>
        @endif
      </select>
    </div>
    <div>
      <label for="agent-sort" class="label">{{ $t('filters.sort') }}</label>
      <select id="agent-sort" name="sort" class="field !py-2 !w-auto" onchange="this.form.requestSubmit()">
        @foreach (\App\Http\Controllers\Admin\AgentRequestController::SORTS as $sort)
          <option value="{{ $sort }}" @selected($filters['sort'] === $sort)>{{ $t('filters.sort_'.$sort) }}</option>
        @endforeach
      </select>
    </div>
    <div class="flex gap-2">
      <button class="btn btn-primary btn-sm !py-2.5">{{ $t('filters.apply') }}</button>
      @if ($filtered || $filters['sort'] !== 'newest')
        <a href="{{ route('admin.agent-requests.index', $status ? ['status' => $status->value] : []) }}" class="btn btn-ghost btn-sm !py-2.5" data-clear-search><span aria-hidden="true">×</span> {{ $t('filters.clear') }}</a>
      @endif
    </div>
  </form>

  @if ($filtered)
    <p class="text-sm text-muted mt-3" role="status">{{ trans_choice('admin_agent_requests.filters.results', $applications->total(), ['count' => $applications->total()]) }}</p>
  @endif

  <div class="card overflow-hidden mt-4">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-ocean-50 text-ocean-800">
          <tr>
            <th class="text-start font-semibold p-3">{{ $t('columns.company') }}</th>
            <th class="text-start font-semibold p-3">{{ $t('columns.contact') }}</th>
            <th class="text-start font-semibold p-3">{{ $t('columns.status') }}</th>
            <th class="text-start font-semibold p-3">{{ $t('columns.received') }}</th>
            <th class="p-3"><span class="sr-only">{{ $t('columns.actions') }}</span></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($applications as $a)
            <tr class="border-t border-line hover:bg-page">
              <td class="p-3"><a href="{{ route('admin.agent-requests.show', $a) }}" class="font-bold text-ocean-700 hover:underline">{{ $a->company_name }}</a>@if ($a->country)<p class="text-xs text-muted">{{ \App\Support\Countries::name($a->country, 'en') }}</p>@endif</td>
              <td class="p-3">{{ $a->contact_name }}<p class="text-xs text-muted break-all">{{ $a->email }}@if ($a->full_phone) · <span dir="ltr">{{ $a->full_phone }}</span>@endif</p></td>
              <td class="p-3">@include('admin.partials.badge', ['status' => $a->status])</td>
              <td class="p-3 whitespace-nowrap text-muted">{{ Format::date($a->created_at, 'j M, H:i') }}</td>
              <td class="p-3 text-end"><a href="{{ route('admin.agent-requests.show', $a) }}" class="btn btn-ghost btn-sm">{{ $t('open') }}</a></td>
            </tr>
          @empty
            <tr><td colspan="5" class="p-8 text-center text-muted">{{ $filtered ? $t('empty_search') : ($status ? $t('empty_status') : $t('empty')) }}</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
  <div class="mt-5">{{ $applications->links() }}</div>
@endsection
