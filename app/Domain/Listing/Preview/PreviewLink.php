<?php

namespace App\Domain\Listing\Preview;

use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A private link to a listing's buyer-view preview (Sprint 44.3).
 *
 * @property int $id
 * @property int $listing_id
 * @property string $token_hash
 * @property int|null $created_by
 * @property bool $can_approve
 * @property Carbon $expires_at
 * @property Carbon|null $approved_at
 * @property string|null $approved_name
 * @property int $views
 * @property-read Listing $listing
 */
class PreviewLink extends Model
{
    protected $table = 'listing_preview_links';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['can_approve' => 'boolean', 'expires_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
