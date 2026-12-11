<?php

namespace App\Domain\Billing\Promo;

use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A promo code for seller packages on one storefront (or SoldSolo's own, when storefront_id is
 * empty). Percent codes store basis points (1000 = 10%); amount codes store cents.
 *
 * @property int $id
 * @property int|null $storefront_id
 * @property string $code
 * @property string|null $description
 * @property string $kind percent | amount
 * @property int $amount
 * @property list<string>|null $package_slugs
 * @property int|null $max_uses
 * @property int $uses
 * @property Carbon|null $starts_at
 * @property Carbon|null $expires_at
 * @property bool $active
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read Storefront|null $storefront
 * @property-read User|null $creator
 */
class PromoCode extends Model
{
    protected $fillable = ['storefront_id', 'code', 'description', 'kind', 'amount', 'package_slugs', 'max_uses', 'starts_at', 'expires_at', 'active', 'created_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'package_slugs' => 'array',
            'max_uses' => 'integer',
            'uses' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Storefront, $this>
     */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function label(): string
    {
        return $this->kind === 'percent'
            ? rtrim(rtrim(number_format($this->amount / 100, 2), '0'), '.').'% off'
            : '$'.rtrim(rtrim(number_format($this->amount / 100, 2), '0'), '.').' off';
    }

    public function isUsable(): bool
    {
        return $this->active
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->expires_at === null || $this->expires_at->isFuture())
            && ($this->max_uses === null || $this->uses < $this->max_uses);
    }

    /**
     * @return array{id: int, code: string, description: string|null, kind: string, amount: int, label: string, package_slugs: list<string>, max_uses: int|null, uses: int, starts_at: string|null, expires_at: string|null, active: bool, usable: bool}
     */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'description' => $this->description,
            'kind' => $this->kind,
            'amount' => $this->amount,
            'label' => $this->label(),
            'package_slugs' => $this->package_slugs ?? [],
            'max_uses' => $this->max_uses,
            'uses' => $this->uses,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'active' => $this->active,
            'usable' => $this->isUsable(),
        ];
    }
}
