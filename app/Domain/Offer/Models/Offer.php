<?php

namespace App\Domain\Offer\Models;

use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A buyer's written offer on a listing. The terms live in versions: the buyer's first offer, their
 * updates and the seller's counters, in order. Nothing here is a contract.
 *
 * @property int $id
 * @property string $token
 * @property int $listing_id
 * @property int|null $agency_id
 * @property int|null $owner_user_id
 * @property int $contact_id
 * @property int|null $conversation_id
 * @property string $status submitted, countered, accepted, declined, withdrawn, expired, lapsed or fell_through
 * @property string $awaiting seller, buyer or none
 * @property string $source web or entered
 * @property int|null $current_version_id
 * @property Carbon|null $open_until
 * @property Carbon|null $buyer_confirmed_at
 * @property Carbon|null $mobile_verified_at
 * @property Carbon|null $deferred_at
 * @property Carbon|null $decided_at
 * @property int|null $offer_round_id
 * @property Carbon|null $final_confirmed_at
 * @property Carbon|null $held_for_id_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Listing|null $listing
 * @property-read Contact|null $contact
 * @property-read Conversation|null $conversation
 * @property-read OfferVersion|null $current
 */
class Offer extends Model
{
    /** Offers still in play: the seller or the buyer has something to answer. */
    public const OPEN = ['submitted', 'countered'];

    public const STATUSES = [
        'submitted' => 'Waiting for the seller',
        'countered' => 'Countered: waiting for the buyer',
        'accepted' => 'Accepted',
        'declined' => 'Declined',
        'withdrawn' => 'Withdrawn',
        'expired' => 'Expired',
        'lapsed' => 'No longer available',
        'fell_through' => 'Accepted, then fell through',
    ];

    /** The same statuses in the buyer's own words, where the seller's view would confuse them (Sprint 26.3). */
    public const BUYER_STATUSES = [
        'submitted' => 'Sent: waiting for the seller',
        'countered' => 'The seller has countered: your answer is needed',
    ];

    /** Shown to the buyer while the offer waits for their ID. */
    public const HELD_LABEL = 'Waiting for you to verify your ID';

    protected $fillable = ['token', 'listing_id', 'agency_id', 'owner_user_id', 'contact_id', 'conversation_id', 'status', 'awaiting', 'source',
        'current_version_id', 'open_until', 'buyer_confirmed_at', 'mobile_verified_at', 'deferred_at', 'decided_at', 'offer_round_id', 'final_confirmed_at', 'held_for_id_at'];

    protected function casts(): array
    {
        return ['open_until' => 'datetime', 'buyer_confirmed_at' => 'datetime', 'mobile_verified_at' => 'datetime', 'deferred_at' => 'datetime', 'decided_at' => 'datetime', 'final_confirmed_at' => 'datetime', 'held_for_id_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<OfferVersion, $this>
     */
    public function current(): BelongsTo
    {
        return $this->belongsTo(OfferVersion::class, 'current_version_id');
    }

    /**
     * @return HasMany<OfferResponse, $this>
     */
    public function responses(): HasMany
    {
        return $this->hasMany(OfferResponse::class)->orderBy('id');
    }

    /**
     * @return HasMany<OfferVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(OfferVersion::class)->orderBy('number');
    }

    /**
     * Offers the seller can see: not held back waiting for the buyer's ID.
     *
     * @param  Builder<Offer>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('held_for_id_at');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function buyerStatusLabel(): string
    {
        return self::BUYER_STATUSES[$this->status] ?? $this->statusLabel();
    }
}
