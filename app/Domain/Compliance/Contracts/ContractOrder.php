<?php

namespace App\Domain\Compliance\Contracts;

use App\Domain\Billing\Models\Order;
use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A contract of sale bundle ordered from SoldSolo's partner conveyancing firm (Sprint 17.1).
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $order_id
 * @property string $state
 * @property int $price_cents
 * @property string $partner_name
 * @property string|null $partner_email
 * @property string $status needs_details, ordered, in_progress, ready or cancelled
 * @property list<string>|null $owners
 * @property string|null $title_reference
 * @property string|null $notes
 * @property string|null $token_hash
 * @property Carbon|null $ordered_at
 * @property Carbon|null $started_at
 * @property Carbon|null $due_at
 * @property Carbon|null $ready_at
 * @property Carbon $created_at
 * @property-read Listing|null $listing
 * @property-read Order|null $order
 */
class ContractOrder extends Model
{
    public const OPEN = ['needs_details', 'ordered', 'in_progress'];

    public const STATUSES = [
        'needs_details' => 'Waiting for your details',
        'ordered' => 'Ordered',
        'in_progress' => 'In progress',
        'ready' => 'Ready',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = ['listing_id', 'order_id', 'state', 'price_cents', 'partner_name', 'partner_email', 'status', 'owners', 'title_reference', 'notes',
        'token_hash', 'ordered_at', 'started_at', 'due_at', 'ready_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['owners' => 'array', 'ordered_at' => 'datetime', 'started_at' => 'datetime', 'due_at' => 'datetime', 'ready_at' => 'datetime', 'price_cents' => 'integer'];
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function label(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
