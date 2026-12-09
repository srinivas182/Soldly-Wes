<?php

namespace App\Domain\Buyer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something a buyer did before (or without) signing in that now belongs to their account: a
 * contact record (and through it, offers, inspection bookings and enquiries), a disclosure link or
 * a signing request. Claimed only through a verified email or mobile.
 *
 * @property int $id
 * @property int $user_id
 * @property string $linkable_type contact | disclosure_link | envelope_signer
 * @property int $linkable_id
 * @property string $matched_by email | mobile
 * @property Carbon|null $created_at
 */
class BuyerLink extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'linkable_type', 'linkable_id', 'matched_by'];
}
