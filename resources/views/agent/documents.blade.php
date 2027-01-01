{{-- Agent portal → Company documents (App\Http\Controllers\Agent\DocumentController): the agent's own commercial register
     and tax card (App\Support\AgentDocuments), and a field for one never sent. Words: agent.documents. --}}
@extends('agent.layout')
@use('App\Support\AgentDocuments')

@section('title', __('agent.documents.title'))

@section('agent')
  <h1 class="font-display font-bold text-2xl sm:text-3xl">{{ __('agent.documents.heading') }}</h1>
  <p class="text-muted mt-1">{{ __('agent.documents.intro') }}</p>
  @include('partials.files-error', ['class' => 'mt-4'])

  <div class="grid md:grid-cols-2 gap-4 mt-6">
    @foreach (AgentDocuments::names() as $document)
      @php($uploaded = auth('web')->user()->hasDocument($document))
      <section class="card p-5" data-document="{{ $document }}" data-uploaded="{{ $uploaded ? 'yes' : 'no' }}">
        @if ($uploaded)
          @php($info = auth('web')->user()->documentInfo($document))
          @php($url = route('agent.documents.show', $document))
          <div class="flex items-center gap-3">
            <span class="grid place-items-center w-11 h-11 shrink-0 rounded-xl bg-ocean-50 text-ocean-600"><i data-icon="{{ $info['image'] ? 'image' : 'file' }}" class="w-5 h-5"></i></span>
            <div class="min-w-0">
              <h2 class="font-display font-semibold text-lg">{{ AgentDocuments::label($document) }}</h2>
              <p class="text-sm text-muted"><bdi>{{ $info['type'] }}</bdi> · <bdi>{{ $info['size'] }}</bdi></p>
            </div>
          </div>
          <div class="flex flex-wrap gap-2 mt-4">
            <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm"><i data-icon="eye" class="w-4 h-4"></i> {{ __('agent.documents.view') }}</a>
            <a href="{{ $url }}?download=1" class="btn btn-outline btn-sm"><i data-icon="download" class="w-4 h-4"></i> {{ __('agent.documents.download') }}</a>
          </div>
        @else
          <p class="text-sm font-semibold text-sun-600 mb-3">{{ __('agent.documents.missing') }}</p>
          <form method="POST" action="{{ route('agent.documents.store', $document) }}" enctype="multipart/form-data" class="grid gap-3" novalidate data-submit-once>
            @csrf
            @include('partials.file-field', ['document' => $document])
            <button class="btn btn-primary btn-sm justify-self-start">{{ __('agent.documents.upload') }}</button>
          </form>
        @endif
      </section>
    @endforeach
  </div>
  <p class="text-sm text-muted mt-4">{{ __('agent.documents.change') }}</p>
@endsection

@push('scripts')
  <script src="@asset('assets/js/file-fields.js')"></script>
@endpush
