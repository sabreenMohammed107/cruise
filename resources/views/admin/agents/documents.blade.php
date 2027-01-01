{{-- The commercial register and tax card of an application or an agent account: private files, opened through the panel
     (App\Support\AgentDocuments). Pages: admin/agent-requests/show, admin/agents/show.
     $owner: the application or the account. $open: fn (document) => address of its file.
     Optional $store: fn (document) => address to upload it to, on an application not approved yet, where a missing
     document stands in the way (red). Without it the card only shows the files, and a missing one is just that. --}}
@use('App\Support\AgentDocuments')
<ul class="grid lg:grid-cols-2 gap-4" data-agent-documents>
  @foreach (AgentDocuments::names() as $document)
    @php($uploaded = $owner->hasDocument($document))
    <li class="rounded-2xl border {{ $uploaded || ! isset($store) ? 'border-line' : 'border-[#C42F2F]/30 bg-[#FDF0F0]/50' }} p-4 min-w-0" data-document="{{ $document }}" data-uploaded="{{ $uploaded ? 'yes' : 'no' }}">
      <div class="flex items-center gap-4">
        @if ($uploaded)
          @php($info = $owner->documentInfo($document))
          <a href="{{ $open($document) }}" target="_blank" rel="noopener" class="shrink-0 w-16 h-16 rounded-xl border border-line bg-white grid place-items-center overflow-hidden" aria-label="{{ __('agent_documents.admin.preview') }}: {{ AgentDocuments::label($document) }}">
            @if ($info['image'])
              <img src="{{ $open($document) }}" alt="" class="w-full h-full object-cover">
            @else
              <span class="text-sm font-bold text-[#C42F2F]">PDF</span>
            @endif
          </a>
        @else
          <span class="shrink-0 w-16 h-16 rounded-xl border border-dashed {{ isset($store) ? 'border-[#C42F2F]/40 text-[#C42F2F]' : 'border-line text-muted' }} grid place-items-center"><i data-icon="{{ isset($store) ? 'alert' : 'file' }}" class="w-6 h-6"></i></span>
        @endif
        <div class="min-w-0">
          <p class="font-bold">{{ AgentDocuments::label($document) }}</p>
          @if ($uploaded)
            <p class="text-xs text-muted">{{ $info['type'] }} · {{ $info['size'] }}</p>
            <div class="flex flex-wrap gap-2 mt-2">
              <a href="{{ $open($document) }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm !py-1.5"><i data-icon="eye" class="w-4 h-4"></i> {{ __('agent_documents.admin.preview') }}</a>
              <a href="{{ $open($document) }}?download=1" class="btn btn-outline btn-sm !py-1.5"><i data-icon="download" class="w-4 h-4"></i> {{ __('agent_documents.admin.download') }}</a>
            </div>
          @else
            <p class="text-sm font-semibold {{ isset($store) ? 'text-[#C42F2F]' : 'text-muted' }}">{{ __('agent_documents.admin.missing') }}</p>
          @endif
        </div>
      </div>
      @isset($store)
        <form method="POST" action="{{ $store($document) }}" enctype="multipart/form-data" class="mt-4 pt-4 border-t border-line flex flex-wrap items-start gap-3" novalidate data-submit-once>
          @csrf
          @include('partials.file-field', ['document' => $document, 'replace' => $uploaded, 'span' => 'flex-1 basis-56', 'hideLabel' => true])
          <button class="btn {{ $uploaded ? 'btn-outline' : 'btn-primary' }} btn-sm mt-3">{{ __('agent_documents.admin.'.($uploaded ? 'replace' : 'upload')) }}</button>
        </form>
      @endisset
    </li>
  @endforeach
</ul>
