<?php

namespace App\Domain\Verification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The result of a buyer's ID check. No ID numbers or images: the name and year of birth the bank or
 * document confirmed, the method and the provider's reference.
 *
 * @property int $id
 * @property string|null $mobile_hash
 * @property string|null $email_hash
 * @property int|null $contact_id
 * @property string $method connectid or document
 * @property string $status verified or failed
 * @property string|null $given_name
 * @property string|null $family_name
 * @property int|null $birth_year
 * @property string|null $provider
 * @property string|null $provider_ref
 * @property int|null $agency_id
 * @property int|null $owner_user_id
 * @property int|null $listing_id
 * @property Carbon|null $verified_at
 * @property Carbon|null $expires_at
 */
class BuyerVerification extends Model
{
    protected $fillable = ['mobile_hash', 'email_hash', 'contact_id', 'method', 'status', 'given_name', 'family_name', 'birth_year', 'provider', 'provider_ref',
        'agency_id', 'owner_user_id', 'listing_id', 'verified_at', 'expires_at'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'expires_at' => 'datetime', 'birth_year' => 'integer'];
    }

    public function name(): string
    {
        return trim(($this->given_name ?? '').' '.($this->family_name ?? ''));
    }

    public function label(): string
    {
        return $this->method === 'connectid' ? 'ID verified through '.($this->provider ?? 'their bank') : 'ID verified with a document';
    }
}
