<?php

namespace App\Domain\Rental\Models;

use App\Domain\Verification\Models\BuyerVerification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A renter's saved application (Sprint 17.3), opened with a code emailed to them and reused for
 * every home they apply for.
 *
 * @property int $id
 * @property string $email
 * @property string|null $name
 * @property string|null $mobile
 * @property array<string, mixed>|null $profile
 * @property int|null $buyer_verification_id
 * @property Carbon|null $last_seen_at
 * @property-read BuyerVerification|null $verification
 */
class RentalApplicant extends Model
{
    protected $fillable = ['email', 'name', 'mobile', 'profile', 'buyer_verification_id', 'last_seen_at'];

    protected function casts(): array
    {
        return ['profile' => 'array', 'last_seen_at' => 'datetime'];
    }

    /** @return BelongsTo<BuyerVerification, $this> */
    public function verification(): BelongsTo
    {
        return $this->belongsTo(BuyerVerification::class, 'buyer_verification_id');
    }

    /** @return HasMany<RentalApplicationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(RentalApplicationDocument::class)->whereNull('file_deleted_at')->whereNull('removed_at');
    }

    /** @return HasMany<RentalApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(RentalApplication::class);
    }

    public function idVerified(): bool
    {
        $v = $this->verification;

        return $v !== null && $v->status === 'verified' && $v->expires_at !== null && $v->expires_at->isFuture();
    }
}
