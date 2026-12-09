<?php

namespace App\Domain\Offer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How a listing takes offers.
 *
 * @property int $id
 * @property int $listing_id
 * @property bool $accepting
 * @property bool $pre_auction
 * @property string $transparency hidden, rank or highest
 * @property bool $require_id
 * @property string $vendor_mode agent_responds or vendor_responds
 * @property array<string, mixed>|null $vendor_instructions
 * @property bool $notify_earlier
 * @property Carbon|null $closes_at
 */
class ListingOfferSettings extends Model
{
    public const TRANSPARENCY = [
        'hidden' => 'Hidden: buyers see only their own offer',
        'rank' => 'Rank only: buyers see whether theirs is the highest',
        'highest' => 'Show the highest: buyers see the highest offer price',
    ];

    protected $table = 'listing_offer_settings';

    protected $fillable = ['listing_id', 'accepting', 'pre_auction', 'transparency', 'require_id', 'vendor_mode', 'vendor_instructions', 'notify_earlier', 'closes_at'];

    protected $attributes = ['accepting' => true, 'pre_auction' => false, 'transparency' => 'hidden', 'require_id' => false, 'vendor_mode' => 'agent_responds', 'notify_earlier' => true];

    protected function casts(): array
    {
        return ['accepting' => 'boolean', 'pre_auction' => 'boolean', 'require_id' => 'boolean', 'notify_earlier' => 'boolean', 'vendor_instructions' => 'array', 'closes_at' => 'datetime'];
    }

    public static function for(int $listingId): self
    {
        return self::query()->firstOrNew(['listing_id' => $listingId]);
    }
}
