<?php

namespace App\Domain\Sale\Models;

use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A sale in progress, from an accepted offer to settlement (or until it falls through).
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $agency_id
 * @property int|null $offer_id
 * @property int|null $offer_version_id
 * @property int|null $buyer_contact_id
 * @property string $state
 * @property int $price_cents
 * @property string $status open | unconditional | settled | fell_through
 * @property Carbon|null $contract_signed_at
 * @property Carbon|null $exchanged_at
 * @property Carbon|null $cooling_off_ends_at
 * @property Carbon|null $unconditional_at
 * @property Carbon|null $settlement_due_on
 * @property Carbon|null $settled_at
 * @property Carbon|null $fell_through_at
 * @property bool $show_price
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Listing $listing
 * @property-read Offer|null $offer
 * @property-read OfferVersion|null $version
 * @property-read Contact|null $buyer
 */
class Sale extends Model
{
    public const STATUSES = ['open' => 'Under contract', 'unconditional' => 'Unconditional', 'settled' => 'Settled', 'fell_through' => 'Fell through'];

    /**
     * The sale's status in plain words. Until the contract binds (signed, or exchanged in NSW and the
     * ACT) an accepted offer is not "under contract" yet, so it says so (Sprint 26.3).
     */
    public function statusLabel(): string
    {
        if ($this->status === 'open') {
            if ($this->contract_signed_at === null && $this->exchanged_at === null) {
                return 'Offer accepted, contract not signed yet';
            }
            if (in_array($this->state, ['NSW', 'ACT'], true) && $this->exchanged_at === null) {
                return 'Contract signed, not exchanged yet';
            }
        }

        return self::STATUSES[$this->status] ?? $this->status;
    }

    protected $fillable = ['listing_id', 'agency_id', 'offer_id', 'offer_version_id', 'buyer_contact_id', 'state', 'price_cents', 'status',
        'contract_signed_at', 'exchanged_at', 'cooling_off_ends_at', 'unconditional_at', 'settlement_due_on', 'settled_at', 'fell_through_at', 'show_price'];

    protected function casts(): array
    {
        return ['contract_signed_at' => 'datetime', 'exchanged_at' => 'datetime', 'cooling_off_ends_at' => 'datetime', 'unconditional_at' => 'datetime',
            'settlement_due_on' => 'date', 'settled_at' => 'datetime', 'fell_through_at' => 'datetime', 'show_price' => 'boolean', 'price_cents' => 'integer'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /**
     * @return BelongsTo<OfferVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(OfferVersion::class, 'offer_version_id');
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'buyer_contact_id')->withoutGlobalScopes();
    }

    /**
     * @return HasMany<SaleMilestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(SaleMilestone::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['open', 'unconditional'], true);
    }

    public function priceText(): string
    {
        return '$'.number_format(intdiv($this->price_cents, 100));
    }
}
