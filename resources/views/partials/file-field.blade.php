{{-- The file field of an agent's document, commercial register or tax card (App\Support\AgentDocuments): on "Become an
     agent", in the agent portal and in the admin panel. The browser's own file input covers the box, see-through, so a
     click, a dropped file and the keyboard all reach it, while the words are the page's (the browser would say "No file
     chosen" in its own language). Style: theme.css (.file-box). assets/js/file-fields.js shows the chosen file and
     refuses a wrong type or too large a file before anything is sent.
     $document: the field's name. Optional: $replace, there is a file already; $required (yes unless false); $span;
     $hideLabel, the document is named right above. --}}
@use('App\Support\AgentDocuments')
@use('App\Support\MediaLibrary')
@php
  $error = $errors->first($document);
  $choose = __('agent_documents.'.(($replace ?? false) ? 'replace' : 'choose'));
  $hint = __('agent_documents.hint', ['max' => AgentDocuments::megabytes(AgentDocuments::maxBytes())]);
@endphp
<div class="min-w-0 {{ $span ?? '' }}" data-file-field
     data-max-bytes="{{ AgentDocuments::maxBytes() }}" data-max-total="{{ MediaLibrary::maxPostBytes() }}"
     data-size-kb="{{ __('agent_documents.size.kb') }}" data-size-mb="{{ __('agent_documents.size.mb') }}"
     data-msg-type="{{ AgentDocuments::error('mimes', $document) }}" data-msg-size="{{ AgentDocuments::error('max', $document) }}"
     data-msg-total="{{ __('agent_documents.errors.too_large', ['max' => AgentDocuments::megabytes(MediaLibrary::maxPostBytes())]) }}">
  <label class="{{ ($hideLabel ?? false) ? 'sr-only' : 'label' }}" for="{{ $document }}">{{ AgentDocuments::label($document) }}</label>
  <div class="file-box {{ $error ? 'is-invalid' : '' }}">
    <span class="file-box-icon" data-file-icon><i data-icon="upload" class="w-5 h-5"></i></span>
    <span class="min-w-0 flex-1">
      {{-- <bdi>: a file name keeps its own direction and stays on the page's side --}}
      <span class="block truncate font-semibold text-sm"><bdi data-file-name>{{ $choose }}</bdi></span>
      <span class="block text-xs text-muted" id="{{ $document }}-hint" data-file-note>{{ $hint }}</span>
    </span>
    <input id="{{ $document }}" name="{{ $document }}" type="file" accept="{{ AgentDocuments::accept() }}" @if ($required ?? true) required @endif
           aria-describedby="{{ $document }}-hint {{ $document }}-err" @if ($error) aria-invalid="true" @endif>
  </div>
  <p class="err {{ $error ? 'show' : '' }}" id="{{ $document }}-err" aria-live="polite">{{ $error }}</p>
  @if (! $error && $errors->any())
    {{-- The page was loaded again because of another field (without the script): the chosen file is gone --}}
    <p class="text-xs font-semibold text-sun-600 mt-1.5" data-file-again>{{ __('agent_documents.again') }}</p>
  @endif
</div>
