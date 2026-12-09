<?php

namespace App\Domain\Vault\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One version of one document, given to one buyer, and what they did with it.
 *
 * @property int $id
 * @property int $disclosure_link_id
 * @property int $document_id
 * @property int $document_version_id
 * @property Carbon $given_at
 * @property Carbon|null $opened_at
 * @property Carbon|null $downloaded_at
 * @property Carbon|null $acknowledged_at
 * @property string|null $ack_ip
 * @property string|null $ack_agent
 * @property Carbon|null $superseded_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DisclosureLink $link
 * @property-read Document $document
 * @property-read DocumentVersion $version
 */
class DocumentShare extends Model
{
    protected $fillable = ['disclosure_link_id', 'document_id', 'document_version_id', 'given_at', 'opened_at', 'downloaded_at', 'acknowledged_at', 'ack_ip', 'ack_agent', 'superseded_at'];

    protected function casts(): array
    {
        return ['given_at' => 'datetime', 'opened_at' => 'datetime', 'downloaded_at' => 'datetime', 'acknowledged_at' => 'datetime', 'superseded_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<DisclosureLink, $this>
     */
    public function link(): BelongsTo
    {
        return $this->belongsTo(DisclosureLink::class, 'disclosure_link_id');
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    /**
     * @return BelongsTo<DocumentVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'document_version_id');
    }

    public function current(): bool
    {
        return $this->superseded_at === null;
    }
}
