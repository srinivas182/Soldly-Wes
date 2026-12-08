<?php

namespace App\Domain\Syndication\Models;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Enums\PortalListingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A listing's state on one portal.
 *
 * @property int $id
 * @property int $listing_id
 * @property int $portal_id
 * @property PortalListingStatus $status
 * @property string|null $portal_listing_id
 * @property string|null $last_error
 * @property Carbon|null $last_sent_at
 * @property Carbon|null $last_live_at
 * @property int $attempts
 * @property string|null $ad_url
 * @property list<array{key: string, message: string, fix: string|null, blocks: bool}>|null $problems
 */
class ListingPortalState extends Model
{
    protected $fillable = ['listing_id', 'portal_id', 'status', 'portal_listing_id', 'last_error', 'last_sent_at', 'last_live_at', 'attempts', 'ad_url', 'problems'];

    protected function casts(): array
    {
        return [
            'status' => PortalListingStatus::class,
            'last_sent_at' => 'datetime',
            'last_live_at' => 'datetime',
            'problems' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    /**
     * @return BelongsTo<Portal, $this>
     */
    public function portal(): BelongsTo
    {
        return $this->belongsTo(Portal::class);
    }
}
