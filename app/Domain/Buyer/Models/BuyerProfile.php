<?php

namespace App\Domain\Buyer\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A buyer's ready-to-buy profile: filled once, it fills every offer form. Sellers only ever see
 * the badges this leads to (ID verified, finance), never the profile itself.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $mobile E.164
 * @property Carbon|null $mobile_verified_at
 * @property string|null $conveyancer_name
 * @property string|null $conveyancer_email
 * @property bool $open_to_contact
 * @property Carbon|null $emails_stopped_at
 * @property-read User $user
 */
class BuyerProfile extends Model
{
    protected $fillable = ['user_id', 'mobile', 'mobile_verified_at', 'conveyancer_name', 'conveyancer_email', 'open_to_contact', 'emails_stopped_at'];

    protected function casts(): array
    {
        return ['mobile_verified_at' => 'datetime', 'open_to_contact' => 'boolean', 'emails_stopped_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifiedMobile(): ?string
    {
        return $this->mobile_verified_at !== null ? $this->mobile : null;
    }

    /** The mobile as an Australian buyer would type it: 04xx xxx xxx. */
    public function localMobile(): string
    {
        return $this->mobile !== null && str_starts_with($this->mobile, '+61') ? '0'.substr($this->mobile, 3) : (string) $this->mobile;
    }
}
