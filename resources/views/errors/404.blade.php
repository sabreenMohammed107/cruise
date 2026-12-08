{{-- 404 in the site's style (SEO_AUDIT_REPORT.md, C7): a mistyped address or a cruise that has sailed. Not indexed. --}}
@extends('layouts.app')

@section('title', __('site.errors.not_found_title'))
@section('robots', 'noindex,follow')

@section('content')
  <main class="flex-1 w-full max-w-lg mx-auto px-4 sm:px-6 py-16 sm:py-24 text-center">
    <span class="inline-grid place-items-center w-16 h-16 rounded-2xl bg-ocean-50 text-ocean-600"><i data-icon="ship" class="w-8 h-8"></i></span>
    <h1 class="font-display font-bold text-3xl mt-5">{{ __('site.errors.not_found') }}</h1>
    <p class="text-muted mt-3">{{ __('site.errors.not_found_text') }}</p>
    <div class="mt-8 flex flex-wrap justify-center gap-3">
      <a href="{{ route('cruises.index') }}" class="btn btn-primary">{{ __('site.errors.see_cruises') }}</a>
      <a href="{{ route('home') }}" class="btn btn-ghost">{{ __('site.errors.home') }}</a>
    </div>
  </main>
@endsection
