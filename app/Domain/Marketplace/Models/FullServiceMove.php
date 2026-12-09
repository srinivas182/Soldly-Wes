<?php

namespace App\Domain\Marketplace\Models;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A private seller moving their listing to an agency for full service (Sprint 10.5).
 *
 * @property int $id
 * @property int $listing_id
 * @property int $seller_id
 * @property int $agency_id
 * @property int|null $agent_user_id
 * @property int|null $help_task_id
 * @property string $status requested | agreement_sent | moved | declined | cancelled
 * @property string|null $seller_note
 * @property string|null $commission_percent
 * @property int|null $marketing_cents
 * @property string|null $agency_note
 * @property int $referral_bps
 * @property int|null $envelope_id
 * @property int|null $order_id
 * @property int $refund_cents
 * @property Carbon|null $accepted_at
 * @property Carbon|null $moved_at
 * @property string|null $decline_reason
 * @property int|null $sold_price
 * @property int|null $referral_due_cents
 * @property Carbon|null $referral_invoiced_at
 * @property Carbon $created_at
 * @property-read Listing $listing
 * @property-read User $seller
 * @property-read Agency $agency
 * @property-read User|null $agent
 */
class FullServiceMove extends Model
{
    public const OPEN = ['requested', 'agreement_sent'];

    protected $fillable = ['listing_id', 'seller_id', 'agency_id', 'agent_user_id', 'help_task_id', 'status', 'seller_note', 'referral_bps'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime', 'moved_at' => 'datetime', 'referral_invoiced_at' => 'datetime', 'referral_bps' => 'integer', 'refund_cents' => 'integer',
            'marketing_cents' => 'integer', 'sold_price' => 'integer', 'referral_due_cents' => 'integer'];
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_user_id');
    }

    public function referralPercent(): int
    {
        return intdiv($this->referral_bps, 100);
    }
}
