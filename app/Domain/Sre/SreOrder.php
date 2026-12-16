<?php

namespace App\Domain\Sre;

use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An SRE package ordered for a listing (Sprint 31.2). SRE invoices the agent; Soldly keeps this copy
 * for information. Since Sprint 48.2, with SRE paid through Stripe, it is charged first and sent once paid.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $agency_id
 * @property int|null $user_id
 * @property string $package_id
 * @property string $name
 * @property int $price_cents
 * @property string $status awaiting_payment (Sprint 48.2), paid (paid, not yet with SRE), ordered, active, cancelled or failed
 * @property string|null $external_id
 * @property Carbon|null $created_at
 */
class SreOrder extends Model
{
    protected $fillable = ['listing_id', 'agency_id', 'user_id', 'package_id', 'name', 'price_cents', 'status', 'external_id'];

    protected function casts(): array
    {
        return ['price_cents' => 'integer'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return array{id: int, name: string, price_cents: int, status: string, at: string|null} */
    public function toRow(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'price_cents' => $this->price_cents, 'status' => $this->status, 'at' => $this->created_at?->toIso8601String()];
    }
}
