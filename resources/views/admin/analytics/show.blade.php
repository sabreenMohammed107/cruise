@extends('layouts.admin')
@use('App\Reports\ReportFilters')

{{-- Admin → Analytics (App\Reports\AnalyticsReport, Admin\AnalyticsController): header, the reports' filter bar,
     the charts (analytics.body) and the printed / PDF version (reports/partials/print: A4 sheets with the banners). --}}
@section('title', 'Analytics')

@section('content')
  @php($minutes = (int) $computedAt->diffInMinutes(now()))

  <div id="report-content">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="font-display font-bold text-2xl sm:text-3xl">Analytics</h1>
        <p class="text-muted mt-1 text-sm">
          <span class="font-semibold text-ink">{{ $filters->periodLabel() }}</span>
          @if ($comparison) · compared with {{ ReportFilters::label(...$comparison) }} @endif
          · amounts in {{ $currency }}@if ($currency === 'EGP'), each at the rate of its own day @endif
        </p>
        {{-- Printed only: what the figures cover and who printed them --}}
        <p class="print-only text-xs text-muted mt-1">
          Filters: {{ implode(' · ', $filters->describe()) ?: 'none' }} · printed {{ now()->format('j M Y, H:i') }} by {{ auth()->user()->name }}
        </p>
        @if (auth()->user()->isSeller())
          <p class="mt-2 no-print"><span class="tag tag-ocean">Seller</span> <span class="text-muted text-sm">These figures cover the bookings assigned to you.</span></p>
        @endif
      </div>
      <div class="flex flex-wrap items-center gap-2 no-print">
        <span class="text-xs text-muted">Updated {{ $minutes < 1 ? 'just now' : $minutes.' min ago' }}</span>
        <a href="{{ route('admin.analytics', $filters->query() + $report->extraQuery(request()) + ['fresh' => 1]) }}" class="btn btn-ghost btn-sm" title="Work the figures out again now">Refresh</a>
        <button type="button" onclick="window.print()" class="btn btn-outline btn-sm"><i data-icon="printer" class="w-4 h-4"></i> Print / PDF</button>
        <a href="{{ route('admin.analytics.export', $filters->query() + $report->extraQuery(request())) }}" class="btn btn-primary btn-sm"><i data-icon="download" class="w-4 h-4"></i> Export to Excel</a>
      </div>
    </div>

    @include('admin.reports.partials.filters')

    @include($report->view())
  </div>

  @include('admin.reports.partials.print', ['printTitle' => 'Analytics · '.$filters->periodLabel()])
@endsection
