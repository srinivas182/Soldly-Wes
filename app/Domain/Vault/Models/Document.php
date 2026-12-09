<?php

namespace App\Domain\Vault\Models;

use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A document in a listing's vault: the contract, a disclosure statement, a certificate or a report.
 * Every upload is a new version; nothing is overwritten.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $agency_id
 * @property string $kind
 * @property string $title
 * @property string $sharing private | on_request | buyers
 * @property int|null $current_version_id
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Listing $listing
 * @property-read DocumentVersion|null $current
 */
class Document extends Model
{
    use SoftDeletes;

    public const SHARING = ['private' => 'Only you', 'on_request' => 'Buyers who ask (you approve)', 'buyers' => 'Every buyer who asks or makes an offer'];

    protected $fillable = ['listing_id', 'agency_id', 'kind', 'title', 'sharing', 'current_version_id', 'created_by'];

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<DocumentVersion, $this>
     */
    public function current(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'current_version_id');
    }

    /**
     * @return HasMany<DocumentVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version');
    }

    public function kindLabel(): string
    {
        $kinds = (array) config('compliance.kinds');

        return (string) ($kinds[$this->kind] ?? 'Document');
    }
}
