<?php

namespace App\Domain\Proposals\Models;

use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\PipelineDeal;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * A digital proposal to an owner (Sprint 11.3): opened from a private link, tracked by section.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $pipeline_deal_id
 * @property int $agent_id
 * @property string $token_hash
 * @property string $token_encrypted
 * @property string $status draft | sent | accepted | declined | withdrawn
 * @property string|null $intro
 * @property string|null $about
 * @property string $method_of_sale
 * @property int|null $price_low
 * @property int|null $price_high
 * @property list<array{address: string, price: int, sold: string, notes?: string|null, source: string}>|null $comparables
 * @property list<array{item: string, cost_cents: int}>|null $marketing
 * @property string|null $commission_percent
 * @property string|null $fees_note
 * @property array{count: int|null, strong: int|null}|null $demand
 * @property list<array<string, mixed>>|null $reviews
 * @property Carbon|null $sent_at
 * @property Carbon|null $first_viewed_at
 * @property Carbon|null $last_viewed_at
 * @property int $view_count
 * @property Carbon|null $accepted_at
 * @property string|null $accepted_name
 * @property Carbon $created_at
 * @property-read Agency $agency
 * @property-read PipelineDeal $deal
 * @property-read User $agent
 */
class Proposal extends Model
{
    public const METHODS = ['private_treaty' => 'Private sale (a price guide)', 'auction' => 'Auction', 'expressions_of_interest' => 'Expressions of interest', 'tender' => 'Tender'];

    public const SECTIONS = ['intro' => 'Introduction', 'price' => 'Price and comparable sales', 'demand' => 'Buyers looking now', 'method' => 'Method of sale',
        'marketing' => 'Marketing plan', 'fees' => 'Commission and fees', 'agent' => 'Your agent', 'reviews' => 'Reviews', 'about' => 'About the agency'];

    protected $fillable = ['agency_id', 'pipeline_deal_id', 'agent_id', 'token_hash', 'token_encrypted', 'status', 'intro', 'about', 'method_of_sale', 'price_low', 'price_high',
        'comparables', 'marketing', 'commission_percent', 'fees_note', 'demand', 'reviews'];

    protected function casts(): array
    {
        return ['comparables' => 'array', 'marketing' => 'array', 'demand' => 'array', 'reviews' => 'array', 'sent_at' => 'datetime', 'first_viewed_at' => 'datetime',
            'last_viewed_at' => 'datetime', 'accepted_at' => 'datetime', 'price_low' => 'integer', 'price_high' => 'integer', 'view_count' => 'integer'];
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

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** @return HasMany<ProposalView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(ProposalView::class);
    }

    public function url(): string
    {
        return url('/proposals/'.Crypt::decryptString($this->token_encrypted));
    }

    public function marketingTotal(): int
    {
        return (int) array_sum(array_column($this->marketing ?? [], 'cost_cents'));
    }

    public function commissionCents(): ?int
    {
        $price = $this->price_high ?? $this->price_low;

        return $price !== null && $this->commission_percent !== null ? (int) round($price * 100 * (float) $this->commission_percent / 100) : null;
    }
}
