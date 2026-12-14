{{-- Contact messages (Admin\ContactController::index). Admins and supervisors: every message, filtered by unread and
     by who it is assigned to (step 61); a seller: only the messages assigned to them. Words: admin_contact_messages. --}}
@extends('layouts.admin')
@use('App\Support\Format')
@use('Illuminate\Support\Str')

@php
  $t = fn (string $k, array $r = []) => __("admin_contact_messages.$k", $r);
  $me = auth('admin')->id();
  // The filters are combined: each link keeps the other one (All clears both)
  $url = fn (array $q) => route('admin.contact-messages.index', array_filter($q + ['unread' => $unreadOnly ? 1 : null, 'assigned' => $assigned]));
  $staffId = $assigned && ctype_digit($assigned) ? $assigned : '';
  $filtered = $unreadOnly || $assigned;
@endphp

@section('title', $t('title'))

@section('content')
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display font-bold text-2xl sm:text-3xl">{{ $t('title') }}</h1>
      <p class="text-muted mt-1">{{ $assigns ? $t('intro') : $t('intro_mine') }}</p>
    </div>
  </div>

  <div class="flex flex-wrap items-center gap-2 mt-5" aria-label="{{ $t('filters.label') }}">
    <a href="{{ route('admin.contact-messages.index') }}" class="btn btn-sm {{ $filtered ? 'btn-ghost' : 'btn-primary' }}" @unless ($filtered) aria-current="page" @endunless>{{ $t('filters.all') }}</a>
    <a href="{{ $url(['unread' => $unreadOnly ? null : 1]) }}" class="btn btn-sm {{ $unreadOnly ? 'btn-primary' : 'btn-ghost' }}" @if ($unreadOnly) aria-current="page" @endif>{{ $t('filters.unread', ['count' => $unreadCount]) }}</a>
    @if ($assigns)
      <a href="{{ $url(['assigned' => $assigned === 'me' ? null : 'me']) }}" class="btn btn-sm {{ $assigned === 'me' ? 'btn-primary' : 'btn-ghost' }}" @if ($assigned === 'me') aria-current="page" @endif data-filter="mine">{{ $t('filters.mine', ['count' => $mineCount]) }}</a>
      <a href="{{ $url(['assigned' => $assigned === 'none' ? null : 'none']) }}" class="btn btn-sm {{ $assigned === 'none' ? 'btn-primary' : 'btn-ghost' }}" @if ($assigned === 'none') aria-current="page" @endif data-filter="unassigned">{{ $t('filters.unassigned', ['count' => $unassignedCount]) }}</a>

      <form method="GET" action="{{ route('admin.contact-messages.index') }}" class="flex items-center gap-2 ms-auto">
        @if ($unreadOnly)<input type="hidden" name="unread" value="1">@endif
        <label for="filter-assigned" class="text-sm font-semibold text-muted whitespace-nowrap">{{ $t('filters.staff') }}</label>
        <select id="filter-assigned" name="assigned" class="field !py-1.5 !w-auto min-w-[11rem] text-sm" onchange="this.form.submit()">
          <option value="">{{ $t('filters.staff_any') }}</option>
          @include('admin.bookings.assignee-options', ['selected' => $staffId])
        </select>
        <noscript><button class="btn btn-outline btn-sm">{{ $t('filters.apply') }}</button></noscript>
      </form>
    @endif
  </div>


  <div class="card overflow-hidden mt-5">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-ocean-50 text-ocean-800">
          <tr>
            <th class="text-start font-semibold p-3">{{ $t('columns.from') }}</th>
            <th class="text-start font-semibold p-3">{{ $t('columns.message') }}</th>
            <th class="text-start font-semibold p-3">{{ $t('columns.assigned_to') }}</th>
            <th class="text-start font-semibold p-3">{{ $t('columns.received') }}</th>
            <th class="p-3"><span class="sr-only">{{ $t('columns.actions') }}</span></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($messages as $m)
            <tr class="border-t border-line hover:bg-page {{ $m->is_read ? '' : 'bg-ocean-50/40' }}">
              <td class="p-3">
                <a href="{{ route('admin.contact-messages.show', $m) }}" class="{{ $m->is_read ? 'font-semibold' : 'font-bold' }} text-ocean-700 hover:underline">{{ $m->name }}</a>
                @unless ($m->is_read)<span class="tag tag-ocean ms-1">{{ $t('new') }}</span>@endunless
                <p class="text-xs text-muted break-all">{{ $m->email }}</p>
              </td>
              <td class="p-3 max-w-md {{ $m->is_read ? 'text-muted' : '' }}" dir="auto">{{ Str::limit($m->message, 110) }}</td>
              <td class="p-3 whitespace-nowrap" data-assigned-cell>
                @if ($assigns)
                  {{-- Assign right from the list: saved as soon as a name is chosen (back to this page, filters kept) --}}
                  <form method="POST" action="{{ route('admin.contact-messages.assign', $m) }}">
                    @csrf @method('PATCH')
                    <label for="assign-{{ $m->id }}" class="sr-only">{{ $t('assign.row_label', ['name' => $m->name]) }}</label>
                    <select id="assign-{{ $m->id }}" name="assigned_to" onchange="this.form.submit()"
                            class="field !py-1.5 !px-2 !w-auto text-xs min-w-36 {{ $m->assigned_to ? 'font-semibold' : '!bg-sun-50 !border-sun-100 text-sun-600 font-semibold' }}">
                      <option value="">{{ $t('unassigned') }}</option>
                      @include('admin.bookings.assignee-options', ['selected' => $m->assigned_to, 'assignedUser' => $m->assignedTo])
                    </select>
                    <noscript><button class="btn btn-ghost btn-sm">{{ $t('assign.save') }}</button></noscript>
                  </form>
                @elseif ($m->assignedTo)
                  <span class="inline-flex items-center gap-1.5 font-semibold"><i data-icon="user" class="w-4 h-4 text-ocean-600"></i>{{ $m->assignedTo->name }}@if ($m->assigned_to === $me) <span class="text-xs text-muted font-normal">{{ $t('you') }}</span>@endif</span>
                @else
                  <span class="tag tag-sun">{{ $t('unassigned') }}</span>
                @endif
              </td>
              <td class="p-3 whitespace-nowrap text-muted">{{ Format::date($m->created_at, 'j M, H:i') }}</td>
              <td class="p-3 text-end whitespace-nowrap">
                <a href="{{ route('admin.contact-messages.show', $m) }}" class="btn btn-ghost btn-sm">{{ $t('open') }}</a>
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="p-8 text-center text-muted">
              {{ match (true) {
                  ! $assigns && ! $unreadOnly => $t('empty.mine'),
                  (bool) $assigned => $t('empty.filtered'),
                  $unreadOnly => $t('empty.unread'),
                  default => $t('empty.all'),
              } }}
            </td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
  <div class="mt-5">{{ $messages->links() }}</div>
@endsection
