<?php

namespace App\Domain\Vault\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One upload of a document. The file is stored encrypted; the hash is of the original bytes, so a
 * copy can always be proved to be the same document.
 *
 * @property int $id
 * @property int $document_id
 * @property int $version
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size_bytes
 * @property string $sha256
 * @property Carbon|null $issued_on
 * @property string|null $issued_on_source seller | ai
 * @property int|null $uploaded_by
 * @property string $uploaded_role
 * @property string|null $uploaded_name
 * @property Carbon|null $scanned_at
 * @property string|null $scan_result
 * @property Carbon|null $file_deleted_at
 * @property Carbon|null $created_at
 * @property-read Document $document
 */
class DocumentVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['document_id', 'version', 'disk', 'path', 'original_name', 'mime', 'size_bytes', 'sha256', 'issued_on', 'issued_on_source',
        'uploaded_by', 'uploaded_role', 'uploaded_name', 'scanned_at', 'scan_result', 'file_deleted_at'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'scanned_at' => 'datetime', 'file_deleted_at' => 'datetime', 'size_bytes' => 'integer', 'version' => 'integer'];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }
}
