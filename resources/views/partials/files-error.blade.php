{{-- One line for a problem with a form's files as a whole: together over PHP's post_max_size, so nothing of the form
     arrived (bootstrap/app.php sends the visitor back with ?files=too-large). assets/js/file-fields.js uses it too. --}}
@php($tooLarge = request('files') === 'too-large')
<p class="err {{ $tooLarge ? 'show' : '' }} {{ $class ?? '' }}" data-files-error role="alert">{{ $tooLarge ? __('agent_documents.errors.too_large', ['max' => \App\Support\AgentDocuments::megabytes(\App\Support\MediaLibrary::maxPostBytes())]) : '' }}</p>
