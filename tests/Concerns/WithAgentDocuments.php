<?php

namespace Tests\Concerns;

use App\Support\AgentDocuments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The commercial register and tax card that come with every "Become an agent" application
 * (App\Support\AgentDocuments), on a fake private disk.
 */
trait WithAgentDocuments
{
    /** A real 1×1 PNG (no GD needed). */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /** @var list<resource> the uploads' temporary files: gone when these are closed */
    private array $uploads = [];

    /** Run by Laravel's setUp(), like every setUp{Trait}. */
    protected function setUpWithAgentDocuments(): void
    {
        Storage::fake(AgentDocuments::DISK);
    }

    /** @return array{commercial_register: UploadedFile, tax_card: UploadedFile} both files, as sent with a form */
    protected function documents(): array
    {
        return ['commercial_register' => $this->pdf(), 'tax_card' => $this->png()];
    }

    /** An application or an agent account with both files uploaded. */
    protected function withDocuments(Model $owner): Model
    {
        AgentDocuments::save($owner, $this->documents());

        return $owner;
    }

    protected function pdf(string $name = 'السجل التجاري.pdf', int $bytes = 0): UploadedFile
    {
        return $this->upload($name, str_pad("%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n", $bytes));
    }

    protected function png(string $name = 'Tax card.png'): UploadedFile
    {
        return $this->upload($name, base64_decode(self::PNG));
    }

    /**
     * A real upload of a temporary file: its type is read from the content, as for a browser upload (Laravel's
     * UploadedFile::fake() takes it from the name, so a renamed file would pass for what its name says).
     */
    protected function upload(string $name, string $content): UploadedFile
    {
        $this->uploads[] = $file = tmpfile();
        fwrite($file, $content);

        return new UploadedFile(stream_get_meta_data($file)['uri'], $name, null, null, true);
    }

    /** @return list<string> everything kept on the private disk */
    protected function keptFiles(): array
    {
        return Storage::disk(AgentDocuments::DISK)->allFiles();
    }
}
