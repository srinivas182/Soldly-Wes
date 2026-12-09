<?php

namespace App\Domain\Esign\Models;

use App\Domain\Listing\Models\Listing;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Models\DocumentVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One document sent for signing, to signers in order.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $agency_id
 * @property int|null $sale_id
 * @property int $document_id
 * @property int $document_version_id
 * @property string $kind contract | offer_acceptance | disclosure | other
 * @property string $title
 * @property string $status sent | completed | declined | voided
 * @property bool $initial_pages
 * @property int|null $signed_version_id
 * @property string|null $sealed_sha256
 * @property int|null $created_by
 * @property Carbon|null $sent_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Listing $listing
 * @property-read Document $document
 * @property-read DocumentVersion $version
 * @property-read DocumentVersion|null $signedVersion
 */
class Envelope extends Model
{
    public const KINDS = ['contract' => 'Contract of sale', 'offer_acceptance' => 'Offer and Acceptance', 'disclosure' => 'Disclosure statement', 'task_agreement' => 'Get Help task agreement', 'full_service' => 'Change to full service', 'agency_agreement' => 'Listing authority', 'other' => 'Other document'];

    public const STATUSES = ['sent' => 'Out for signing', 'completed' => 'Signed by everyone', 'declined' => 'Declined', 'voided' => 'Cancelled'];

    protected $fillable = ['listing_id', 'agency_id', 'sale_id', 'document_id', 'document_version_id', 'kind', 'title', 'status', 'initial_pages',
        'signed_version_id', 'sealed_sha256', 'created_by', 'sent_at', 'completed_at', 'voided_at', 'void_reason'];

    protected function casts(): array
    {
        return ['initial_pages' => 'boolean', 'sent_at' => 'datetime', 'completed_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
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

    /**
     * @return BelongsTo<DocumentVersion, $this>
     */
    public function signedVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'signed_version_id');
    }

    /**
     * @return HasMany<EnvelopeSigner, $this>
     */
    public function signers(): HasMany
    {
        return $this->hasMany(EnvelopeSigner::class)->orderBy('position');
    }

    /**
     * @return HasMany<EnvelopeEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(EnvelopeEvent::class)->orderBy('id');
    }

    public function open(): bool
    {
        return $this->status === 'sent';
    }
}
