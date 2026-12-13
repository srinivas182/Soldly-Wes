<?php

namespace App\Domain\Syndication\Launches;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Models\Portal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A listing's launch through Soldly's portal accounts (Sprint 31.1): charged once, when the
 * listing first goes live on realestate.com.au or Domain there.
 *
 * @property int $id
 * @property int $listing_id
 * @property int $agency_id
 * @property int|null $portal_id
 * @property string $status free, due or charged
 * @property int $amount_cents
 * @property string $period
 * @property string|null $stripe_invoice_item
 * @property Carbon|null $created_at
 * @property-read Listing|null $listing
 * @property-read Portal|null $portal
 */
class PortalLaunch extends Model
{
    public const FREE = 'free';

    public const DUE = 'due';

    public const CHARGED = 'charged';

    protected $fillable = ['listing_id', 'agency_id', 'portal_id', 'status', 'amount_cents', 'period', 'stripe_invoice_item'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Portal, $this>
     */
    public function portal(): BelongsTo
    {
        return $this->belongsTo(Portal::class);
    }
}
