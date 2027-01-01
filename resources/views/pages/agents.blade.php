{{-- "Become an agent" (AgentController). Every heading, text, button and benefit card comes from $sections
     (Admin → Cruise pages → Become an agent, config/pages.php → agents); fixed words (form labels, buttons) from
     lang/{en,ar}/pages.php → agents, and agent_documents.php for the commercial register and tax card.
     Applications are read in Admin → Agents → Agent requests. --}}
@extends('layouts.app')
@use('App\Support\AgentDocuments')

@section('title', __('pages.agents.title'))
@section('description', __('pages.agents.description'))
@section('nav', 'agents')

@php
  ['head' => $head, 'program' => $program, 'vision' => $vision, 'benefits' => $benefits, 'form' => $form] = $sections->all();
@endphp

@section('content')
  <main class="flex-1">
    <!-- Page head -->
    <section class="bg-ocean-700 text-white">
      <div class="max-w-site mx-auto px-4 sm:px-6 py-12 sm:py-20">
        @include('partials.breadcrumb', ['tone' => 'light', 'items' => [[__('pages.breadcrumb.home'), route('home')], [__('pages.breadcrumb.agents'), null]]])
        @if ($head->filledBi('eyebrow'))<p class="font-semibold text-lagoon-400 uppercase tracking-wide text-sm">{{ $head->bi('eyebrow') }}</p>@endif
        <h1 class="font-display font-bold text-4xl sm:text-5xl mt-2">{{ $head->bi('title') }}</h1>
        @if ($head->filledBi('body'))<p class="mt-4 text-lg text-ocean-100 max-w-[60ch] leading-relaxed">{{ $head->bi('body') }}</p>@endif
        @if ($head->filledBi('primary_label'))
          <a href="{{ $head->primaryHref() }}" class="btn btn-accent btn-lg mt-8">{{ $head->bi('primary_label') }} <i data-icon="arrow-right" class="w-4 h-4 rtl:rotate-180"></i></a>
        @endif
      </div>
    </section>

    <!-- Program and vision -->
    @if ($program->is_visible || $vision->is_visible)
      <section class="max-w-site mx-auto px-4 sm:px-6 pt-12 sm:pt-16 grid md:grid-cols-2 gap-5">
        @foreach ([[$program, 'ship'], [$vision, 'globe']] as [$section, $icon])
          @continue (! $section->is_visible)
          <article class="card p-6 sm:p-8">
            <span class="grid place-items-center w-12 h-12 rounded-xl bg-ocean-50 text-ocean-600"><i data-icon="{{ $icon }}" class="w-6 h-6"></i></span>
            <h2 class="font-display font-bold text-2xl mt-4">{{ $section->bi('title') }}</h2>
            @if ($section->filledBi('body'))<p class="text-muted mt-3 leading-relaxed">{{ $section->bi('body') }}</p>@endif
          </article>
        @endforeach
      </section>
    @endif

    <!-- Benefits -->
    @if ($benefits->is_visible && $benefits->items->isNotEmpty())
      <section class="max-w-site mx-auto px-4 sm:px-6 pt-14 sm:pt-20">
        <h2 class="font-display font-bold text-3xl sm:text-4xl text-center">{{ $benefits->bi('title') }}</h2>
        <div class="mt-8 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
          @foreach ($benefits->items as $item)
            <div class="rounded-2xl bg-{{ $item->tone }}-50 p-6">
              <span class="grid place-items-center w-12 h-12 rounded-xl bg-white text-{{ $item->tone }}-600"><i data-icon="{{ $item->icon ?: 'check' }}" class="w-6 h-6"></i></span>
              <h3 class="font-display font-semibold text-lg mt-4">{{ $item->bi('title') }}</h3>
              @if ($item->filledBi('text'))<p class="text-muted mt-2 leading-relaxed">{{ $item->bi('text') }}</p>@endif
            </div>
          @endforeach
        </div>
      </section>
    @endif

    <!-- Application form -->
    <section id="apply" class="scroll-mt-24 max-w-site mx-auto px-4 sm:px-6 py-14 sm:py-20">
      <div class="rounded-[28px] bg-ocean-700 text-white p-6 sm:p-10 lg:p-12 grid lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] gap-8 lg:gap-12 items-center">
        <div>
          <h2 class="font-display font-bold text-3xl">{{ $form->bi('title') }}</h2>
          @if ($form->filledBi('body'))<p class="text-ocean-100 mt-3 leading-relaxed">{{ $form->bi('body') }}</p>@endif
        </div>

        <div class="card p-6 sm:p-8 text-ink">
          @if (session('agent_sent'))
            @include('partials.agent-sent')
          @else
            {{-- Shown in the form's place once it is sent in the background (data-keep-files, assets/js/file-fields.js:
                 the chosen files stay when a field needs fixing). Without the script it is an ordinary form. --}}
            <template data-sent>@include('partials.agent-sent')</template>
            <form method="POST" action="{{ route('agents.store') }}#apply" enctype="multipart/form-data" class="grid sm:grid-cols-2 gap-4" novalidate data-submit-once data-keep-files
                  data-msg-sending="{{ __('agent_documents.sending') }}" data-msg-busy="{{ __('agent_documents.errors.busy') }}" data-msg-offline="{{ __('agent_documents.errors.offline') }}"
                  data-msg-refused="{{ __('agent_documents.errors.refused') }}">
              @csrf
              @foreach ([
                  ['company_name', 'text', 'organization'],
                  ['country', 'select', 'country'],
                  ['contact_name', 'text', 'name'],
                  ['email', 'email', 'email'],
              ] as [$name, $type, $autocomplete])
                @if ($type === 'select')
                  {{-- The agency's country (App\Support\Countries): the site's main countries first --}}
                  @php($countries = \App\Support\Countries::options())
                  @php($error = $errors->first($name))
                  <div>
                    <label class="label" for="{{ $name }}">{{ __("pages.agents.fields.$name") }}</label>
                    <select id="{{ $name }}" name="{{ $name }}" class="field {{ $error ? 'is-invalid' : '' }}" autocomplete="{{ $autocomplete }}" @if ($error) aria-invalid="true" aria-describedby="{{ $name }}-err" @endif>
                      <option value="">{{ __("pages.agents.placeholders.$name") }}</option>
                      @foreach ($countries['top'] as $code => $label)
                        <option value="{{ $code }}" @selected(old($name) === $code)>{{ $label }}</option>
                      @endforeach
                      @foreach ($countries['rest'] as $code => $label)
                        <option value="{{ $code }}" @selected(old($name) === $code)>{{ $label }}</option>
                      @endforeach
                    </select>
                    @if ($error)<p class="err show" id="{{ $name }}-err">{{ $error }}</p>@endif
                  </div>
                @else
                  @include('auth.partials.field', [
                      'name' => $name, 'type' => $type, 'autocomplete' => $autocomplete,
                      'label' => __("pages.agents.fields.$name"), 'placeholder' => __("pages.agents.placeholders.$name"),
                  ])
                @endif
              @endforeach
              @include('partials.phone-field', ['label' => __('pages.agents.fields.phone'), 'span' => 'sm:col-span-2'])
              {{-- The company's commercial register and tax card: private files, needed to approve the application --}}
              @foreach (AgentDocuments::names() as $document)
                @include('partials.file-field', ['document' => $document])
              @endforeach
              <p class="text-xs text-muted sm:col-span-2 flex items-center gap-1.5"><i data-icon="lock" class="w-4 h-4 shrink-0"></i> {{ __('agent_documents.private') }}</p>
              @include('partials.honeypot')
              @include('partials.files-error', ['class' => 'sm:col-span-2'])
              <button class="btn btn-primary btn-lg sm:col-span-2">{{ __('pages.agents.send') }}</button>
            </form>
          @endif
        </div>
      </div>
    </section>
  </main>
@endsection

@push('scripts')
  @include('partials.phone-widget')
  <script src="@asset('assets/js/phone-fields.js')"></script>
  <script src="@asset('assets/js/file-fields.js')"></script>
@endpush
