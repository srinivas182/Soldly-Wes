<?php

namespace App\Domain\Network\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A client passed to an agent in the network (Sprint 18.3).
 *
 * @property int $id
 * @property int $agency_id
 * @property string $kind buyer, seller, landlord
 * @property int|null $referrer_member_id
 * @property string|null $referrer_name
 * @property string|null $referrer_email
 * @property int|null $receiver_user_id
 * @property int|null $contact_id
 * @property int|null $deal_id
 * @property int|null $listing_id
 * @property string $client_name
 * @property string|null $client_email
 * @property string|null $client_phone
 * @property string|null $address
 * @property string|null $notes
 * @property string $fee_percent
 * @property string $status offered, accepted, declined, converted, lost
 * @property Carbon|null $respond_by
 * @property Carbon|null $accepted_at
 * @property Carbon|null $converted_at
 * @property string|null $decline_note
 * @property list<int>|null $declined_by
 * @property Carbon|null $created_at
 * @property-read NetworkMember|null $referrer
 * @property-read User|null $receiver
 */
class Referral extends Model
{
    public const KINDS = ['buyer' => 'Buyer', 'seller' => 'Seller', 'landlord' => 'Landlord'];

    protected $table = 'network_referrals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['respond_by' => 'datetime', 'accepted_at' => 'datetime', 'converted_at' => 'datetime', 'declined_by' => 'array'];
    }

    /** @return BelongsTo<NetworkMember, $this> */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(NetworkMember::class, 'referrer_member_id');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_user_id');
    }

    public function referrerName(): string
    {
        return $this->referrer->name ?? (string) $this->referrer_name;
    }
}
