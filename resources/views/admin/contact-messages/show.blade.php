{{-- One contact message (Admin\ContactController::show): admins and supervisors, and the staff member it is assigned
     to (step 61). Words: lang/{en,ar}/admin_contact_messages.php. --}}
@extends('layouts.admin')
@use('App\Support\Format')

@php($t = fn (string $k, array $r = []) => __("admin_contact_messages.$k", $r))

@section('title', $t('show.page_title', ['name' => $msg->name]))

@section('content')
  <nav class="text-sm text-muted mb-3" aria-label="Breadcrumb"><a href="{{ route('admin.contact-messages.index') }}" class="hover:text-ocean-600">{{ $t('title') }}</a> <span class="mx-1">/</span> <span class="text-ink">{{ $msg->name }}</span></nav>

  @include('admin.partials.flash')

  <div class="flex flex-wrap items-start justify-between gap-4">
    <div>
      <h1 class="font-display font-bold text-2xl sm:text-3xl">{{ $msg->name }}</h1>
      <p class="text-muted mt-1">{{ $t('show.received_on', ['date' => Format::date($msg->created_at, 'j M Y, H:i')]) }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
      @if ($msg->phone)
        <a href="https://wa.me/{{ preg_replace('/\D/', '', $msg->full_phone) }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm"><i data-icon="chat" class="w-4 h-4"></i> {{ $t('show.whatsapp') }}</a>
        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $msg->full_phone) }}" class="btn btn-outline btn-sm"><i data-icon="phone" class="w-4 h-4"></i> {{ $t('show.call') }}</a>
      @endif
      <a href="mailto:{{ $msg->email }}?subject={{ rawurlencode($t('show.reply_subject')) }}" class="btn btn-primary btn-sm"><i data-icon="mail" class="w-4 h-4"></i> {{ $t('show.reply') }}</a>
    </div>
  </div>

  <div class="grid lg:grid-cols-3 gap-6 mt-6 items-start">
    <div class="lg:col-span-2 space-y-6">
      <section class="card p-5 sm:p-6">
        <dl class="grid sm:grid-cols-3 gap-5 text-sm">
          <div><dt class="text-xs font-semibold text-muted">{{ $t('show.email') }}</dt><dd class="font-bold mt-0.5 break-all">{{ $msg->email }}</dd></div>
          <div><dt class="text-xs font-semibold text-muted">{{ $t('show.phone') }}</dt><dd class="font-bold mt-0.5" dir="ltr">{{ $msg->full_phone ?: '—' }}</dd></div>
          <div><dt class="text-xs font-semibold text-muted">{{ $t('show.received') }}</dt><dd class="font-bold mt-0.5">{{ Format::date($msg->created_at, 'j M Y, H:i') }}</dd></div>
        </dl>
      </section>

      <section class="card p-5 sm:p-6">
        <h2 class="font-display font-semibold text-lg mb-3">{{ $t('show.message') }}</h2>
        {{-- Escaped, then line breaks kept with CSS (no nl2br / {!! !!}) --}}
        <p class="whitespace-pre-line break-words leading-relaxed" dir="auto">{{ $msg->message }}</p>
      </section>
    </div>

    {{-- Assign to staff (step 61): admins and supervisors choose; the person it is assigned to sees who and when --}}
    <section class="card p-5" id="assign" data-assign-card>
      <h2 class="font-display font-semibold text-lg">{{ $assigns ? $t('assign.heading') : $t('columns.assigned_to') }}</h2>
      @if ($assigns)
        <form method="POST" action="{{ route('admin.contact-messages.assign', $msg) }}" class="mt-3 flex gap-2">
          @csrf @method('PATCH')
          <label for="assigned_to" class="sr-only">{{ $t('assign.field') }}</label>
          <select id="assigned_to" name="assigned_to" class="field !py-2">
            <option value="">{{ $t('assign.none') }}</option>
            @include('admin.bookings.assignee-options', ['selected' => $msg->assigned_to, 'assignedUser' => $msg->assignedTo])
          </select>
          <button class="btn btn-primary btn-sm shrink-0">{{ $t('assign.save') }}</button>
        </form>
        @error('assigned_to')<p class="err show">{{ $message }}</p>@enderror
      @else
        <p class="mt-2 font-bold">{{ $msg->assignedTo?->name ?? $t('unassigned') }}</p>
      @endif

      @if ($msg->assigned_to && $msg->assigned_at)
        <p class="text-sm text-muted mt-3 flex items-start gap-1.5" data-assigned-by>
          <i data-icon="user" class="w-4 h-4 mt-0.5 shrink-0"></i>
          <span>{{ $msg->assignedBy
              ? $t('assign.by', ['name' => $msg->assignedBy->name, 'date' => Format::date($msg->assigned_at, 'j M Y, H:i')])
              : $t('assign.by_unknown', ['date' => Format::date($msg->assigned_at, 'j M Y, H:i')]) }}</span>
        </p>
      @elseif (! $msg->assigned_to)
        <p class="mt-3"><span class="tag tag-sun">{{ $t('unassigned') }}</span> <span class="text-sm text-muted">{{ $t('assign.nobody') }}</span></p>
      @endif

      @if ($assigns)
        <p class="text-xs text-muted mt-3">{{ $t('assign.help') }}</p>
      @endif
    </section>
  </div>

  <div class="flex flex-wrap items-center gap-2 mt-6">
    <form method="POST" action="{{ route('admin.contact-messages.unread', $msg) }}">
      @csrf
      <button class="btn btn-outline btn-sm"><i data-icon="mail" class="w-4 h-4"></i> {{ $t('show.mark_unread') }}</button>
    </form>
    @can('delete-records')
      <form method="POST" action="{{ route('admin.contact-messages.destroy', $msg) }}" onsubmit="return confirm(@js($t('show.delete_confirm')))">
        @csrf @method('DELETE')
        <button class="btn btn-ghost btn-sm text-[#C42F2F]"><i data-icon="x" class="w-4 h-4"></i> {{ $t('show.delete') }}</button>
      </form>
    @endcan
  </div>
@endsection
