<?php

namespace App\Domain\Syndication\Models;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\ChargePortalLaunch;
use App\Domain\Syndication\Jobs\TakeDownOldAd;
use App\Domain\Syndication\PortalHealth;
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
 * @property string|null $via 'soldly' when sent under Soldly's portal account (Sprint 31.1)
 * @property array{agency_id: int, external_id: string|null}|null $moved_from the old ad to take down once this one is live
 */
class ListingPortalState extends Model
{
    protected $fillable = ['listing_id', 'portal_id', 'status', 'portal_listing_id', 'last_error', 'last_sent_at', 'last_live_at', 'attempts', 'ad_url', 'problems', 'via', 'moved_from'];

    protected function casts(): array
    {
        return [
            'status' => PortalListingStatus::class,
            'last_sent_at' => 'datetime',
            'last_live_at' => 'datetime',
            'problems' => 'array',
            'moved_from' => 'array',
        ];
    }

    /** Going live through Soldly's account charges the launch fee once, and takes down a moved listing's old ad (Sprint 31.1). */
    protected static function booted(): void
    {
        static::saved(function (self $state): void {
            if ($state->wasChanged('status') && $state->status === PortalListingStatus::Rejected) {
                $id = $state->id;
                dispatch(fn () => ($s = self::query()->with('portal')->find($id)) !== null ? app(PortalHealth::class)->refused($s) : null)->afterCommit(); // Sprint 31.5

                return;
            }
            if (! $state->wasChanged('status') || $state->status !== PortalListingStatus::Live) {
                return;
            }
            if ($state->via === 'soldly') {
                ChargePortalLaunch::dispatch($state->listing_id, $state->portal_id)->afterCommit();
            }
            if ($state->moved_from !== null) { // moved between accounts: the old ad comes down now
                TakeDownOldAd::dispatch($state->id)->afterCommit();
            }
        });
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
