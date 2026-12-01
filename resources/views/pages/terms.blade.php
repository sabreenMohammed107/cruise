{{-- Terms & conditions and cancellation policy (TermsController). The text: config/cruise_terms.php through
     App\Support\Terms ($terms), the same as the pop-up (core.js SC.ui.openTerms). Fixed words: lang/{en,ar}/pages.php
     → terms. #cancellation is linked from the footer and the booking review step. --}}
@extends('layouts.app')

@section('title', __('pages.terms.title'))
@section('description', __('pages.terms.description'))
@section('nav', 'terms')

@php
  $sections = $terms['sections'];
@endphp

@section('content')
  <main class="flex-1">
    <section class="bg-ocean-700 text-white">
      <div class="max-w-site mx-auto px-4 sm:px-6 py-12 sm:py-16">
        @include('partials.breadcrumb', ['tone' => 'light', 'items' => [[__('pages.breadcrumb.home'), route('home')], [__('pages.breadcrumb.terms'), null]]])
        <h1 class="font-display font-bold text-4xl sm:text-5xl">{{ __('pages.terms.heading') }}</h1>
        @if ($terms['updated'])
          <p class="mt-3 text-sm text-ocean-100">{{ __('pages.terms.updated', ['date' => $terms['updated']->locale(app()->getLocale())->translatedFormat('j F Y')]) }}</p>
        @endif
      </div>
    </section>

    <div class="max-w-site mx-auto px-4 sm:px-6 py-12 sm:py-16 grid lg:grid-cols-[260px_minmax(0,1fr)] gap-8 lg:gap-12 items-start">
      {{-- Contents: a sticky list beside the text on large screens, above it on phones --}}
      <nav class="card p-5 lg:sticky lg:top-24" aria-label="{{ __('pages.terms.contents') }}">
        <h2 class="font-display font-semibold mb-3">{{ __('pages.terms.contents') }}</h2>
        <ol class="grid gap-1.5 text-sm">
          @foreach ($sections as $i => $section)
            <li><a href="#section-{{ $i + 1 }}" class="flex gap-2 text-ink/80 hover:text-ocean-600"><span class="tabular text-muted w-5 shrink-0">{{ $i + 1 }}.</span><span>{{ $section['title'] }}</span></a></li>
          @endforeach
          <li><a href="#cancellation" class="flex gap-2 font-semibold text-ocean-700 hover:text-ocean-600"><span class="tabular w-5 shrink-0">{{ count($sections) + 1 }}.</span><span>{{ __('pages.terms.cancellation') }}</span></a></li>
        </ol>
      </nav>

      <article class="min-w-0 max-w-[75ch] text-[0.97rem] leading-relaxed text-ink/90">
        <div class="grid gap-3 text-base">
          @foreach ($terms['text'] as $paragraph)
            <p @class(['font-semibold text-ink' => $loop->first])>{{ $paragraph }}</p>
          @endforeach
        </div>

        @foreach ($sections as $i => $section)
          <section id="section-{{ $i + 1 }}" class="scroll-mt-28 mt-10">
            <h2 class="font-display font-bold text-xl sm:text-2xl text-ink"><span class="tabular text-ocean-600">{{ $i + 1 }}.</span> {{ $section['title'] }}</h2>
            @include('pages.partials.terms-list', ['items' => $section['items']])
          </section>
        @endforeach

        <section id="cancellation" class="scroll-mt-28 mt-10">
          <h2 class="font-display font-bold text-xl sm:text-2xl text-ink"><span class="tabular text-ocean-600">{{ count($sections) + 1 }}.</span> {{ __('pages.terms.cancellation') }}</h2>
          <p class="mt-2 text-sm text-muted">{{ __('ui.terms.intro') }}</p>
          <div class="mt-4 overflow-x-auto">
            <table class="w-full text-sm border border-line rounded-xl overflow-hidden">
              <thead class="bg-ocean-50 text-ocean-800"><tr><th class="text-start p-3">{{ __('ui.terms.when') }}</th><th class="text-start p-3">{{ __('ui.terms.penalty') }}</th></tr></thead>
              <tbody>
                @foreach ($terms['cancellation'] as [$when, $penalty])
                  <tr class="border-t border-line"><td class="p-3">{{ $when }}</td><td class="p-3 font-bold">{{ $penalty }}</td></tr>
                @endforeach
              </tbody>
            </table>
          </div>
          @include('pages.partials.terms-list', ['items' => $terms['notes']])
        </section>

        <div class="mt-12 rounded-2xl border border-line bg-ocean-50/60 p-5 sm:p-6 flex flex-wrap items-center justify-between gap-4">
          <p class="font-display font-semibold text-lg">{{ __('pages.terms.questions') }}</p>
          <div class="flex flex-wrap gap-2">
            <a href="{{ route('guide') }}" class="btn btn-outline">{{ __('pages.terms.guide') }}</a>
            <a href="{{ route('contact') }}" class="btn btn-primary">{{ __('pages.terms.contact') }}</a>
          </div>
        </div>
      </article>
    </div>
  </main>
@endsection
