{{-- Admin → Agents → New / Edit (AgentResource::formExtra): the company's commercial register and tax card. Both are
     needed for an agent added here, who has no application to approve; an agent already there keeps what they have. --}}
@use('App\Support\AgentDocuments')
<h2 class="font-display font-semibold text-lg">{{ __('agent_documents.admin.title') }}</h2>
<p class="text-sm text-muted mt-1 mb-4">{{ __('agent_documents.admin.'.($record ? 'form_edit' : 'form_new')) }} {{ __('agent_documents.admin.private') }}</p>
@include('partials.files-error', ['class' => 'mb-4'])
@if ($record)
  <div class="mb-5">@include('admin.agents.documents', ['owner' => $record, 'open' => fn (string $document) => route('admin.agents.document', [$record, $document])])</div>
@endif
<div class="grid sm:grid-cols-2 gap-5">
  @foreach (AgentDocuments::names() as $document)
    @include('partials.file-field', ['document' => $document, 'required' => ! $record, 'replace' => (bool) $record?->hasDocument($document)])
  @endforeach
</div>

@push('scripts')
  <script src="@asset('assets/js/file-fields.js')"></script>
@endpush
