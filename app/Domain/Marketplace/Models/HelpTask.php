<?php

namespace App\Domain\Marketplace\Models;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Listing\Models\Listing;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A Get Help task a seller booked.
 *
 * @property int $id
 * @property int $seller_id
 * @property int|null $listing_id
 * @property int|null $price_estimate_id
 * @property int|null $suburb_id
 * @property string $address
 * @property string $state
 * @property string $task_type
 * @property int|null $agency_id
 * @property int|null $agent_profile_id
 * @property int $price_cents
 * @property int $fee_cents
 * @property bool $assisted
 * @property bool $urgent
 * @property Carbon|null $scheduled_for
 * @property Carbon|null $due_by
 * @property string|null $notes
 * @property string|null $seller_mobile
 * @property string $status
 * @property string|null $stripe_customer_id
 * @property string|null $stripe_payment_method
 * @property string|null $stripe_payment_intent
 * @property int $charged_cents
 * @property int $refunded_cents
 * @property int|null $document_id
 * @property int|null $envelope_id
 * @property string|null $agreement_path
 * @property Carbon|null $agreement_accepted_at
 * @property Carbon|null $agreement_due_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $booked_at
 * @property Carbon|null $done_at
 * @property string|null $done_note
 * @property array<string, mixed>|null $proof
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by
 * @property string|null $cancel_reason
 * @property Carbon|null $disputed_at
 * @property string|null $dispute_reason
 * @property Carbon|null $resolved_at
 * @property string|null $resolution
 * @property int|null $resolved_by
 * @property array<string, bool>|null $checklist
 * @property Carbon|null $seller_approved_at
 * @property Carbon|null $first_offered_at
 * @property string|null $stage
 * @property int|null $parent_id
 * @property Carbon|null $created_at
 * @property-read User $seller
 * @property-read Listing|null $listing
 * @property-read PriceEstimate|null $estimate
 * @property-read Agency|null $agency
 * @property-read AgentProfile|null $agent
 * @property-read Collection<int, HelpTaskOffer> $offers
 * @property-read Collection<int, HelpTaskMessage> $messages
 */
class HelpTask extends Model
{
    public const STATUSES = [
        'requested' => 'Waiting for your card',
        'offered' => 'Waiting for the agency to accept',
        'accepted' => 'Accepted: task agreement on its way',
        'approve' => 'Please confirm the agency',
        'agreement_sent' => 'Waiting for you to sign the task agreement',
        'booked' => 'Booked',
        'done' => 'Done: please confirm',
        'confirmed' => 'Done and paid',
        'disputed' => 'Being looked at by SoldSolo',
        'cancelled' => 'Cancelled',
        'unmatched' => 'No agency available',
        'payment_failed' => 'Payment didn\'t go through',
    ];

    /** The same statuses as the agency and its agents see them (Sprint 24.3). */
    public const AGENCY_STATUSES = [
        'requested' => 'The seller is adding a card',
        'offered' => 'Waiting for your answer',
        'accepted' => 'Accepted: the task agreement goes to the seller',
        'approve' => 'Waiting for the seller to confirm you',
        'agreement_sent' => 'Waiting for the seller to sign the task agreement',
        'booked' => 'Booked',
        'done' => 'Done: waiting for the seller to confirm',
        'confirmed' => 'Done and paid',
        'disputed' => 'Being looked at by SoldSolo',
        'cancelled' => 'Cancelled',
        'unmatched' => 'No agency available',
        'payment_failed' => 'The seller\'s payment didn\'t go through',
    ];

    /** Statuses while an agency is (or may be) on the job. */
    public const ACTIVE = ['accepted', 'agreement_sent', 'booked', 'done', 'disputed'];

    protected $fillable = ['seller_id', 'listing_id', 'price_estimate_id', 'suburb_id', 'address', 'state', 'task_type', 'agency_id', 'agent_profile_id', 'price_cents',
        'fee_cents', 'assisted', 'urgent', 'scheduled_for', 'due_by', 'notes', 'seller_mobile', 'status', 'stripe_customer_id', 'stripe_payment_method',
        'stripe_payment_intent', 'charged_cents', 'refunded_cents', 'document_id', 'envelope_id', 'agreement_path', 'agreement_accepted_at', 'agreement_due_at',
        'accepted_at', 'booked_at', 'done_at', 'done_note', 'proof', 'confirmed_at', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'disputed_at',
        'dispute_reason', 'resolved_at', 'resolution', 'resolved_by', 'checklist', 'seller_approved_at', 'first_offered_at', 'stage', 'parent_id'];

    protected function casts(): array
    {
        return ['assisted' => 'boolean', 'urgent' => 'boolean', 'scheduled_for' => 'datetime', 'due_by' => 'date', 'proof' => 'array', 'price_cents' => 'integer',
            'fee_cents' => 'integer', 'charged_cents' => 'integer', 'refunded_cents' => 'integer', 'agreement_accepted_at' => 'datetime', 'agreement_due_at' => 'datetime',
            'accepted_at' => 'datetime', 'booked_at' => 'datetime', 'done_at' => 'datetime', 'confirmed_at' => 'datetime', 'cancelled_at' => 'datetime',
            'disputed_at' => 'datetime', 'resolved_at' => 'datetime', 'checklist' => 'array', 'seller_approved_at' => 'datetime', 'first_offered_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<PriceEstimate, $this> */
    public function estimate(): BelongsTo
    {
        return $this->belongsTo(PriceEstimate::class, 'price_estimate_id');
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<AgentProfile, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(AgentProfile::class, 'agent_profile_id')->withoutGlobalScopes();
    }

    /** @return HasMany<HelpTaskOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(HelpTaskOffer::class)->orderBy('rank');
    }

    /** @return HasMany<HelpTaskMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(HelpTaskMessage::class)->orderBy('id');
    }

    public function label(): string
    {
        return (string) config("marketplace.tasks.{$this->task_type}.label", $this->task_type);
    }

    /** In the seller's words, or (side "agency") the agency's. */
    public function statusLabel(string $side = 'seller'): string
    {
        return Brand::text(($side === 'agency' ? self::AGENCY_STATUSES : self::STATUSES)[$this->status] ?? $this->status);
    }

    /** When the job happens (or is due), in the property's time, for people to read. */
    /** The property's time zone: times are entered and shown in it (Sprint 24.3). */
    public function timezone(): string
    {
        return (string) config('sale.timezones.'.strtoupper((string) $this->state), 'Australia/Sydney');
    }

    public function when(): ?string
    {
        return $this->scheduled_for?->copy()->setTimezone($this->timezone())->format('D j M, g:ia')
            ?? ($this->due_by !== null ? 'by '.$this->due_by->format('D j M') : null);
    }
}
