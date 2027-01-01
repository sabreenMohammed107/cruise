<?php

namespace App\Models\Concerns;

use App\Support\AgentDocuments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The commercial register and tax card of an application (AgentApplication) or an agent account (User): private files,
 * see App\Support\AgentDocuments. The columns are not mass assignable and never leave with the model's array or JSON.
 */
trait HasAgentDocuments
{
    public static function bootHasAgentDocuments(): void
    {
        // Its files go with it, unless the account and its application still share them
        static::deleted(function (Model $record) {
            $paths = array_values($record->only(array_values(AgentDocuments::COLUMNS)));
            DB::afterCommit(fn () => AgentDocuments::discard($paths));
        });
    }

    public function initializeHasAgentDocuments(): void
    {
        $this->makeHidden(array_values(AgentDocuments::COLUMNS));
    }

    public function documentPath(string $document): ?string
    {
        return $this->getAttribute(AgentDocuments::COLUMNS[$document]);
    }

    /** Uploaded, and still on the disk. */
    public function hasDocument(string $document): bool
    {
        $path = $this->documentPath($document);

        return $path !== null && Storage::disk(AgentDocuments::DISK)->exists($path);
    }

    /** @return list<string> the documents still to be uploaded */
    public function missingDocuments(): array
    {
        return array_values(array_filter(AgentDocuments::names(), fn (string $document) => ! $this->hasDocument($document)));
    }

    /**
     * What an uploaded document is, for the pages that list it: "PDF", "1.2 MB" (in the page's language).
     *
     * @return array{type: string, image: bool, size: string}
     */
    public function documentInfo(string $document): array
    {
        $path = $this->documentPath($document);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $bytes = Storage::disk(AgentDocuments::DISK)->size($path);

        return [
            'type' => strtoupper($extension),
            'image' => $extension !== 'pdf',
            // Small files in KB: "0 MB" says nothing
            'size' => $bytes < 1024 ** 2
                ? __('agent_documents.size.kb', ['size' => max(1, (int) round($bytes / 1024))])
                : __('agent_documents.size.mb', ['size' => AgentDocuments::megabytes($bytes)]),
        ];
    }
}
