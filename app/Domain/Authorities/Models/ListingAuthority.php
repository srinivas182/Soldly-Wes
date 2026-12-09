<?php

namespace App\Domain\Authorities\Models;

use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An online listing authority (Sprint 11.4): the agency agreement for one property, with its
 * state's timing, e-signed by every owner and the agent.
 *
 * @property bool|null $just_sold_consent the vendor agreed to just-sold marketing showing the address and price (Sprint 12.5)
 * @property int $id
 * @property int $agency_id
 * @property int $pipeline_deal_id
 * @property int|null $proposal_id
 * @property int|null $listing_id
 * @property int $agent_id
 * @property string $state
 * @property string $form soldly | upload
 * @property string $authority_type sole | exclusive | general | auction
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property int|null $price_low
 * @property int|null $price_high
 * @property list<array{address: string, price: int, sold: string, notes?: string|null, source?: string}>|null $comparables
 * @property string $commission_percent
 * @property string|null $commission_note
 * @property list<array{item: string, cost_cents: int}>|null $marketing
 * @property string|null $disclosures
 * @property list<array{name: string, email: string, mobile: string}> $owners
 * @property string|null $title_reference
 * @property string $status draft | guide_sent | signing | signed | cancelled
 * @property Carbon|null $guide_sent_at
 * @property Carbon|null $signing_opens_at
 * @property bool $cooling_off_waived
 * @property Carbon|null $cooling_off_ends_at
 * @property bool $guide_confirmed
 * @property int|null $envelope_id
 * @property string|null $upload_path
 * @property list<array{low: int, high: int|null, at: string, by: string}>|null $price_changes
 * @property Carbon|null $signed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $reminded_at
 * @property-read Agency $agency
 * @property-read PipelineDeal $deal
 * @property-read Listing|null $listing
 * @property-read User $agent
 */
class ListingAuthority extends Model
{
    public const TYPES = ['exclusive' => 'Exclusive', 'sole' => 'Sole', 'general' => 'General (open)', 'auction' => 'Exclusive, for auction'];

    public const STATUSES = ['draft' => 'Being prepared', 'guide_sent' => 'Guide sent: signing opens soon', 'signing' => 'Out for signing', 'signed' => 'Signed', 'cancelled' => 'Cancelled'];

    protected $fillable = ['agency_id', 'pipeline_deal_id', 'proposal_id', 'agent_id', 'state', 'form', 'authority_type', 'starts_on', 'ends_on', 'price_low', 'price_high',
        'comparables', 'commission_percent', 'commission_note', 'marketing', 'disclosures', 'owners', 'title_reference', 'cooling_off_waived', 'guide_confirmed'];

    protected function casts(): array
    {
        return ['just_sold_consent' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date', 'comparables' => 'array', 'marketing' => 'array', 'owners' => 'array', 'price_changes' => 'array',
            'guide_sent_at' => 'datetime', 'signing_opens_at' => 'datetime', 'cooling_off_ends_at' => 'datetime', 'signed_at' => 'datetime', 'cancelled_at' => 'datetime',
            'reminded_at' => 'datetime', 'cooling_off_waived' => 'boolean', 'guide_confirmed' => 'boolean', 'price_low' => 'integer', 'price_high' => 'integer'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<PipelineDeal, $this> */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(PipelineDeal::class, 'pipeline_deal_id');
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** Is the listing still held back: not signed, or (NSW) still in its cooling-off period? */
    public function holdsListingBack(): bool
    {
        return $this->status !== 'signed' || ($this->cooling_off_ends_at !== null && $this->cooling_off_ends_at->isFuture());
    }
}
