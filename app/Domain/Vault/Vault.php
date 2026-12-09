<?php

namespace App\Domain\Vault;

use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Vault\Jobs\ReadDocumentDate;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A listing's document vault. Files are checked (type by their first bytes, size), scanned for
 * malware, hashed, encrypted and stored in Sydney. Every upload is a new version of a document, so
 * the seller can always show which version a buyer received.
 */
class Vault
{
    /** First bytes of the file types the vault accepts. */
    private const SIGNATURES = [
        'application/pdf' => '%PDF',
        'image/jpeg' => "\xFF\xD8\xFF",
        'image/png' => "\x89PNG",
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => "PK\x03\x04",
    ];

    private const EXTENSIONS = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx'];

    public function __construct(private readonly DocumentScanner $scanner, private readonly AuditLogger $audit) {}

    /**
     * Add a file as a new document, or as the next version of an existing one.
     *
     * @param  array{role?: string, name?: string|null, issued_on?: string|null, title?: string|null}  $meta
     *
     * @throws ValidationException
     */
    public function upload(Listing $listing, UploadedFile $file, string $kind, ?Document $document = null, ?User $by = null, array $meta = []): DocumentVersion
    {
        return $this->store($listing, (string) file_get_contents((string) $file->getRealPath()), $file->getClientOriginalName(), $kind, $document, $by, $meta);
    }

    /**
     * @param  array{role?: string, name?: string|null, issued_on?: string|null, title?: string|null}  $meta
     *
     * @throws ValidationException
     */
    public function store(Listing $listing, string $bytes, string $originalName, string $kind, ?Document $document = null, ?User $by = null, array $meta = []): DocumentVersion
    {
        if ($document !== null && $document->listing_id !== $listing->id) {
            throw ValidationException::withMessages(['file' => 'That document belongs to another listing.']);
        }
        if (! array_key_exists($kind, (array) config('compliance.kinds'))) {
            throw ValidationException::withMessages(['kind' => 'Choose what kind of document this is.']);
        }
        if (strlen($bytes) === 0 || strlen($bytes) > (int) config('compliance.vault.max_kb') * 1024) {
            throw ValidationException::withMessages(['file' => 'Files can be up to '.(int) ((int) config('compliance.vault.max_kb') / 1024).' MB.']);
        }
        $mime = self::sniff($bytes);
        if ($mime === null) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF, Word document, JPEG or PNG.']);
        }

        try {
            $scan = $this->scanner->scan($bytes);
        } catch (InfectedFile) {
            $this->audit->log('document.rejected_infected', $listing, [], ['name' => Str::limit($originalName, 120, '')], $by);
            throw ValidationException::withMessages(['file' => 'This file failed the virus check, so it was not saved.']);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'We could not check this file for viruses just now. Try again in a minute.']);
        }

        $disk = (string) config('compliance.vault.disk');
        $path = 'vault/'.$listing->public_id.'/'.Str::lower((string) Str::ulid()).'.bin';
        Storage::disk($disk)->put($path, Crypt::encryptString($bytes));

        try {
            $version = DB::transaction(function () use ($listing, $bytes, $originalName, $kind, $document, $by, $meta, $mime, $scan, $disk, $path): DocumentVersion {
                $document ??= Document::query()->create([
                    'listing_id' => $listing->id,
                    'agency_id' => $listing->agency_id,
                    'kind' => $kind,
                    'title' => Str::limit(trim((string) ($meta['title'] ?? '')) ?: (string) (config('compliance.kinds')[$kind] ?? 'Document'), 190, ''),
                    'created_by' => $by?->id,
                ]);
                Document::query()->whereKey($document->id)->lockForUpdate()->first();
                $next = (int) DocumentVersion::query()->where('document_id', $document->id)->max('version') + 1;
                $issued = filled($meta['issued_on'] ?? null) ? Carbon::parse((string) $meta['issued_on'])->toDateString() : null;

                $version = DocumentVersion::query()->create([
                    'document_id' => $document->id,
                    'version' => $next,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => Str::limit($originalName, 200, ''),
                    'mime' => $mime,
                    'size_bytes' => strlen($bytes),
                    'sha256' => hash('sha256', $bytes),
                    'issued_on' => $issued,
                    'issued_on_source' => $issued !== null ? 'seller' : null,
                    'uploaded_by' => $by?->id,
                    'uploaded_role' => (string) ($meta['role'] ?? ($listing->seller_id !== null && $by?->id === $listing->seller_id ? 'seller' : 'agent')),
                    'uploaded_name' => $meta['name'] ?? $by?->name,
                    'scanned_at' => $scan === 'clean' ? now() : null,
                    'scan_result' => $scan,
                ]);
                $document->forceFill(['current_version_id' => $version->id])->save();
                $this->audit->log('document.uploaded', $listing, [], ['document' => $document->id, 'version' => $next, 'kind' => $document->kind, 'sha256' => $version->sha256], $by);

                return $version;
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);
            throw $e;
        }

        if ($version->issued_on === null && in_array($version->mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            ReadDocumentDate::dispatch($version->id);
        }

        return $version->setRelation('document', $version->document);
    }

    /** The original bytes of a version. */
    public function read(DocumentVersion $version): string
    {
        abort_if($version->file_deleted_at !== null, 410, 'This file was deleted at the end of its retention period. Its fingerprint and sharing record are kept.');

        return Crypt::decryptString((string) Storage::disk($version->disk)->get($version->path));
    }

    /** A file name for downloads: the title, the version and the right extension. */
    public static function fileName(DocumentVersion $version): string
    {
        $title = Str::slug($version->document->title) ?: 'document';

        return "{$title}-v{$version->version}.".(self::EXTENSIONS[$version->mime] ?? 'bin');
    }

    /**
     * Remove a document from the vault. Its versions stay stored (for the sale record), but it no
     * longer appears or counts.
     */
    public function remove(Document $document, ?User $by): void
    {
        $document->delete();
        $this->audit->log('document.removed', $document->listing, [], ['document' => $document->id, 'kind' => $document->kind], $by);
    }

    public static function sniff(string $bytes): ?string
    {
        foreach (self::SIGNATURES as $mime => $signature) {
            if (str_starts_with($bytes, $signature)) {
                if ($mime === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' && ! str_contains(substr($bytes, 0, 4096), 'word/') && ! str_contains($bytes, '[Content_Types].xml')) {
                    return null;
                }

                return $mime;
            }
        }

        return null;
    }
}
