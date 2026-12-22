{{-- Notification history: every notification of the signed-in staff member (Admin\NotificationController::history).
     Opening one marks it as read (assets/js/admin-notifications.js, the same as in the bell). --}}
@extends('layouts.admin')
@use('App\Support\Format')

@section('title', 'Notifications')

@section('content')
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display font-bold text-2xl sm:text-3xl">Notifications</h1>
      <p class="text-muted mt-1">
        New bookings, and bookings and contact messages assigned to you. Opening one marks it as read.
        @if ($keepDays > 0) Read notifications are kept {{ $keepDays }} days. @endif
      </p>
    </div>
    <form method="POST" action="{{ route('admin.notifications.read-all') }}">
      @csrf
      <button class="btn btn-outline btn-sm" @disabled($unread === 0)><i data-icon="check" class="w-4 h-4"></i> Mark all as read</button>
    </form>
  </div>

  <div class="flex flex-wrap gap-2 mt-5" aria-label="Show">
    @foreach (\App\Http\Controllers\Admin\NotificationController::FILTERS as $key => $label)
      <a href="{{ route('admin.notifications.history', $key === 'all' ? [] : ['show' => $key]) }}"
         class="btn btn-sm {{ $filter === $key ? 'btn-primary' : 'btn-ghost' }}" @if ($filter === $key) aria-current="page" @endif>
        {{ $label }} ({{ $counts[$key] }})
      </a>
    @endforeach
  </div>

  <div class="card overflow-hidden mt-4">
    <ul class="divide-y divide-line">
      @forelse ($notifications as $n)
        @php
          // Same look as the bell (assets/js/admin-notifications.js, KINDS)
          [$icon, $tone, $kind] = match ($n->data['type'] ?? null) {
              'booking_assigned' => ['user', 'bg-sun-50 text-sun-600', 'Booking assigned to me'],
              'contact_message_assigned' => ['chat', 'bg-lagoon-50 text-lagoon-600', __('admin_contact_messages.notification.kind')],
              'reconfirm_requested' => ['alert', 'bg-sun-50 text-sun-600', 'Reconfirm request'],
              default => ['ship', 'bg-ocean-50 text-ocean-600', 'New booking'],
          };
          $url = $n->data['url'] ?? null;
        @endphp
        <li class="{{ $n->read_at ? '' : 'bg-ocean-50/40' }}">
          <a href="{{ $url ?? '#' }}" data-notif-id="{{ $n->id }}" data-read="{{ $n->read_at ? 1 : 0 }}" class="flex items-start gap-3 p-4 hover:bg-page">
            <span class="mt-0.5 shrink-0 grid place-items-center w-9 h-9 rounded-full {{ $tone }}">
              <i data-icon="{{ $icon }}" class="w-4 h-4"></i>
            </span>
            <span class="min-w-0 flex-1">
              <span class="block text-sm {{ $n->read_at ? 'text-muted' : 'font-semibold text-ink' }}">{{ $n->data['message'] ?? '' }}</span>
              <span class="block text-xs text-muted mt-1">
                {{ $kind }} · {{ Format::date($n->created_at, 'j M Y, H:i') }}
                @if ($n->read_at) · read {{ Format::date($n->read_at, 'j M, H:i') }} @endif
              </span>
            </span>
            @unless ($n->read_at)<span class="tag tag-ocean shrink-0">New</span>@endunless
          </a>
        </li>
      @empty
        <li class="p-8 text-center text-muted">
          {{ match ($filter) { 'unread' => 'No unread notifications.', 'all' => 'No notifications yet.', default => 'Nothing here yet.' } }}
        </li>
      @endforelse
    </ul>
  </div>
  <div class="mt-5">{{ $notifications->links() }}</div>
@endsection
