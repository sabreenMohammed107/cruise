<?php

namespace App\Support;

use App\Models\AgentApplication;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The two papers of an agent's company: the commercial register and the tax card. Required on the "Become an agent"
 * form, kept on the application (agent_requests), and copied to the agent account on approval, which is refused while
 * one is missing (App\Services\AgentAccounts).
 *
 * Private: kept on the "local" disk (storage/app/private/agent-documents), never under public/. Opened only by an
 * admin (Admin\AgentRequestController::document, Admin\AgentController::document) or by the agent whose account it is
 * (Agent\DocumentController::show).
 *
 * Agents from before have none, and nothing stops them signing in: they (or an admin) can add them any time.
 * Words: lang/{en,ar}/agent_documents.php.
 */
final class AgentDocuments
{
    public const DISK = 'local';

    public const DIR = 'agent-documents';

    /** Form field => its column, the same on agent_requests and users. */
    public const COLUMNS = [
        'commercial_register' => 'commercial_register_path',
        'tax_card' => 'tax_card_path',
    ];

    /** What the fields accept (checked on the file's content, not only its name) => how it is served. */
    public const TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    public const MAX_MB = 5;

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::COLUMNS);
    }

    public static function label(string $document): string
    {
        return __("agent_documents.labels.$document");
    }

    /** MAX_MB in bytes, or less when PHP's own upload limits are lower. */
    public static function maxBytes(): int
    {
        return MediaLibrary::cappedByPhp(self::MAX_MB * 1024 ** 2);
    }

    /** Bytes as a number of megabytes ("5", "1.5"); the unit is in the texts, in the page's language. */
    public static function megabytes(int $bytes): string
    {
        return Str::before(MediaLibrary::megabytes($bytes), ' ');
    }

    /** The file fields' accept="": extensions and types (iPhones turn a HEIC photo into JPG when JPG is asked for). */
    public static function accept(): string
    {
        return '.'.implode(',.', array_keys(self::TYPES)).','.implode(',', array_unique(self::TYPES));
    }

    /**
     * Rules of the given file fields (both when none is named).
     *
     * @param  mixed  $required  'required', 'nullable', or a rule such as Rule::requiredIf()
     * @return array<string, list<mixed>>
     */
    public static function rules(mixed $required = 'required', ?array $documents = null): array
    {
        return array_fill_keys($documents ?? self::names(), [
            // A field left empty arrives as null: refused by "required", fine otherwise
            'bail', $required, 'nullable', 'file', 'mimes:'.implode(',', array_keys(self::TYPES)), 'max:'.intdiv(self::maxBytes(), 1024),
        ]);
    }

    /** What is wrong with a file, in the page's language. */
    public static function messages(): array
    {
        $messages = [];
        foreach (self::names() as $document) {
            $messages += [
                "$document.required" => self::error('required', $document),
                "$document.file" => self::error('required', $document),
                "$document.mimes" => self::error('mimes', $document),
                "$document.max" => self::error('max', $document),
                // PHP refused it before Laravel saw it, almost always because of its size
                "$document.uploaded" => self::error('uploaded', $document),
            ];
        }

        return $messages;
    }

    /** One message of agent_documents.errors, naming the document. */
    public static function error(string $key, string $document): string
    {
        return __("agent_documents.errors.$key", ['document' => Str::lcfirst(self::label($document)), 'max' => self::megabytes(self::maxBytes())]);
    }

    /**
     * Why an application can't be approved yet, for the panel: in English like the rest of it, then in Arabic.
     *
     * @return array{en: string, ar: string}
     */
    public static function approvalBlocked(): array
    {
        return ['en' => __('agent_documents.approval_blocked', [], 'en'), 'ar' => __('agent_documents.approval_blocked', [], 'ar')];
    }

    /**
     * Keep the uploaded files on an application or an agent account, and save it. Fields without a file keep what was
     * there. If the record can't be saved the new files are removed again; a replaced file goes once the change is in.
     *
     * @param  array<string, UploadedFile|null>  $files  by field name
     */
    public static function save(Model $owner, array $files): void
    {
        $new = $old = [];
        try {
            foreach (array_filter(array_intersect_key($files, self::COLUMNS)) as $document => $file) {
                $new[] = $path = self::store($document, $file);
                $old[] = $owner->getAttribute(self::COLUMNS[$document]);
                $owner->setAttribute(self::COLUMNS[$document], $path);
            }
            $owner->save();
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($new);
            throw $e;
        }

        DB::afterCommit(fn () => self::discard($old));
    }

    /**
     * agent-documents/{document}/{random}.{ext}. The extension comes from the content, so a renamed file can't pass for
     * an image, and nothing of the visitor's file name reaches the disk.
     */
    private static function store(string $document, UploadedFile $file): string
    {
        // rescue(): a folder that can't be made is an exception, a file that can't be written only a false
        $path = rescue(fn () => $file->storeAs(self::DIR.'/'.$document, Str::random(40).'.'.$file->extension(), self::DISK), false);
        if (! $path) {
            // Never an application without its papers: say so on the field, and leave a trace for us
            report(new RuntimeException("An agent's $document could not be written to the ".self::DISK.' disk.'));
            throw ValidationException::withMessages([$document => self::error('failed', $document)]);
        }

        return $path;
    }

    /** Delete files that no application and no account has any more; only ever inside agent-documents/. */
    public static function discard(array $paths): void
    {
        foreach (array_unique(array_filter($paths)) as $path) {
            if (str_starts_with($path, self::DIR.'/') && ! self::inUse($path)) {
                Storage::disk(self::DISK)->delete($path);
            }
        }
    }

    /** An approved application and its account share the same files. */
    private static function inUse(string $path): bool
    {
        foreach ([AgentApplication::query(), User::query()] as $records) {
            foreach (self::COLUMNS as $column) {
                $records->orWhere($column, $path);
            }
            if ($records->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The file itself, shown in the browser or downloaded; 404 when it isn't there. Whoever calls this has checked that
     * the person asking is an admin or the agent it belongs to.
     */
    public static function response(Model $owner, string $document, bool $download = false): StreamedResponse
    {
        abort_unless(isset(self::COLUMNS[$document]) && $owner->hasDocument($document), 404);

        $path = $owner->documentPath($document);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        abort_unless(isset(self::TYPES[$extension]), 404);
        $headers = [
            // The type found from the content when it was uploaded, never the browser's guess
            'Content-Type' => self::TYPES[$extension],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];
        // A photo never runs anything (not set on PDFs: Chrome's PDF viewer refuses sandboxed documents)
        if ($extension !== 'pdf') {
            $headers['Content-Security-Policy'] = 'sandbox';
        }

        // "tax-card-red-sea-travel.pdf": says what it is once downloaded, and plain letters suit every system
        $company = Str::limit(Str::slug((string) $owner->company_name), 80, '') ?: $owner->getKey();
        $name = Str::slug($document.'-'.$company).'.'.$extension;

        return Storage::disk(self::DISK)->response($path, $name, $headers, $download ? 'attachment' : 'inline');
    }
}
