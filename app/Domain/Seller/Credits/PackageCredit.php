<?php

namespace App\Domain\Seller\Credits;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Billing\Models\Order;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Audit\Auditable;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A package bought for a named property (Sprint 30.3), used once to list that property.
 *
 * @property int $id
 * @property string $public_id
 * @property int $seller_package_id
 * @property int|null $order_id
 * @property int $buyer_id
 * @property int|null $agency_id set when an agent bought it upfront for their agency
 * @property string $street_address
 * @property int|null $suburb_id
 * @property string $suburb_name
 * @property string $state
 * @property string $postcode
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int $price_cents
 * @property bool $includes_sre
 * @property string $status pending, available, offered, used, refunded or expired
 * @property int|null $offered_profile_id
 * @property int|null $offered_user_id
 * @property int|null $offered_agency_id
 * @property Carbon|null $offered_at
 * @property Carbon|null $offer_expires_at
 * @property int|null $listing_id
 * @property Carbon|null $used_at
 * @property Carbon|null $expires_at
 * @property-read SellerPackage $package
 * @property-read User $buyer
 * @property-read Order|null $order
 * @property-read Listing|null $listing
 * @property-read AgentProfile|null $offeredProfile
 * @property-read User|null $offeredUser
 * @property-read Agency|null $offeredAgency
 */
class PackageCredit extends Model
{
    use Auditable, HasUlids;

    public const PENDING = 'pending';

    public const AVAILABLE = 'available';

    public const OFFERED = 'offered';

    public const USED = 'used';

    public const REFUNDED = 'refunded';

    public const EXPIRED = 'expired';

    protected $fillable = [
        'seller_package_id', 'order_id', 'buyer_id', 'agency_id', 'street_address', 'suburb_id', 'suburb_name', 'state', 'postcode',
        'latitude', 'longitude', 'price_cents', 'includes_sre', 'status',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'price_cents' => 'integer',
            'includes_sre' => 'boolean',
            'offered_at' => 'datetime',
            'offer_expires_at' => 'datetime',
            'used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function address(): string
    {
        return trim("{$this->street_address}, {$this->suburb_name} {$this->state} {$this->postcode}");
    }

    /** Bought by an agent for their agency, rather than by a seller. */
    public function boughtByAgent(): bool
    {
        return $this->agency_id !== null;
    }

    /**
     * @return BelongsTo<SellerPackage, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SellerPackage::class, 'seller_package_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<AgentProfile, $this>
     */
    public function offeredProfile(): BelongsTo
    {
        return $this->belongsTo(AgentProfile::class, 'offered_profile_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function offeredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'offered_user_id');
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function offeredAgency(): BelongsTo
    {
        return $this->belongsTo(Agency::class, 'offered_agency_id');
    }
}
