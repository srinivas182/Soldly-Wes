<?php

namespace App\Domain\Offer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One set of terms in an offer: the buyer's offer or update, or a counter. Never changed once made.
 *
 * @property int $id
 * @property int $offer_id
 * @property int $number
 * @property int $price_cents
 * @property int|null $deposit_cents
 * @property string|null $deposit_percent
 * @property int|null $settlement_days
 * @property list<array{type: string, days?: int|null, lender?: string|null, details?: string|null}>|null $conditions
 * @property string|null $inclusions
 * @property string|null $exclusions
 * @property list<string>|null $buyer_names
 * @property string|null $conveyancer
 * @property string|null $message
 * @property Carbon|null $open_until
 * @property string $made_by buyer, seller, agent or vendor
 * @property int|null $made_by_user_id
 * @property Carbon $created_at
 * @property-read Offer|null $offer
 */
class OfferVersion extends Model
{
    public const UPDATED_AT = null;

    public const CONDITIONS = [
        'finance' => 'Subject to finance',
        'building_pest' => 'Subject to building and pest inspection',
        'sale_of_home' => 'Subject to selling another home',
        'strata' => 'Subject to strata report',
        'other' => 'Other condition',
    ];

    protected $fillable = ['offer_id', 'number', 'price_cents', 'deposit_cents', 'deposit_percent', 'settlement_days', 'conditions', 'inclusions', 'exclusions',
        'buyer_names', 'conveyancer', 'message', 'open_until', 'made_by', 'made_by_user_id'];

    protected function casts(): array
    {
        return ['conditions' => 'array', 'buyer_names' => 'array', 'open_until' => 'datetime', 'price_cents' => 'integer', 'deposit_cents' => 'integer', 'deposit_percent' => 'decimal:2', 'settlement_days' => 'integer'];
    }

    /**
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** "Subject to finance (21 days, Westpac); building and pest (7 days)" or "No conditions". */
    public function conditionsText(): string
    {
        $parts = [];
        foreach ($this->conditions ?? [] as $c) {
            $label = self::CONDITIONS[$c['type']] ?? 'Condition';
            $extra = array_filter([isset($c['days']) && $c['days'] !== null ? $c['days'].' days' : null, $c['lender'] ?? null, $c['details'] ?? null]);
            $parts[] = $label.($extra !== [] ? ' ('.implode(', ', $extra).')' : '');
        }

        return $parts === [] ? 'No conditions' : implode('; ', $parts);
    }

    public function depositText(): ?string
    {
        if ($this->deposit_cents !== null) {
            return '$'.number_format(intdiv($this->deposit_cents, 100));
        }

        return $this->deposit_percent !== null ? rtrim(rtrim($this->deposit_percent, '0'), '.').'%' : null;
    }

    public function priceText(): string
    {
        return '$'.number_format(intdiv($this->price_cents, 100));
    }
}
