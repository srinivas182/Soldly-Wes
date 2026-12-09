<?php

namespace App\Domain\Offer\Models;

use App\Domain\Contact\Models\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * How a listing takes offers.
 *
 * @property int $id
 * @property int $listing_id
 * @property bool $accepting
 * @property bool $pre_auction
 * @property string $transparency hidden, rank or highest
 * @property bool $require_id to accept an offer
 * @property bool $require_id_to_offer
 * @property string $vendor_mode agent_responds or vendor_responds
 * @property array<string, mixed>|null $vendor_instructions
 * @property bool $notify_earlier
 * @property Carbon|null $closes_at
 * @property int|null $vendor_contact_id
 * @property string|null $vendor_token
 * @property int|null $price_update_cents
 * @property Carbon|null $price_update_due_at
 * @property-read Contact|null $vendor
 */
class ListingOfferSettings extends Model
{
    public const TRANSPARENCY = [
        'hidden' => 'Hidden: buyers see only their own offer',
        'rank' => 'Rank only: buyers see whether theirs is the highest',
        'highest' => 'Show the highest: buyers see the highest offer price',
    ];

    protected $table = 'listing_offer_settings';

    protected $fillable = ['listing_id', 'accepting', 'pre_auction', 'transparency', 'require_id', 'require_id_to_offer', 'vendor_mode', 'vendor_instructions', 'notify_earlier', 'closes_at', 'vendor_contact_id', 'vendor_token', 'price_update_cents', 'price_update_due_at'];

    protected $attributes = ['accepting' => true, 'pre_auction' => false, 'transparency' => 'hidden', 'require_id' => false, 'vendor_mode' => 'agent_responds', 'notify_earlier' => true];

    protected function casts(): array
    {
        return ['accepting' => 'boolean', 'pre_auction' => 'boolean', 'require_id' => 'boolean', 'require_id_to_offer' => 'boolean', 'notify_earlier' => 'boolean', 'vendor_instructions' => 'array', 'closes_at' => 'datetime', 'price_update_due_at' => 'datetime', 'price_update_cents' => 'integer'];
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'vendor_contact_id')->withTrashed();
    }

    public static function for(int $listingId): self
    {
        $settings = self::query()->firstOrNew(['listing_id' => $listingId]);
        if (! $settings->exists) {
            // Agencies can make verified ID their default for every listing (Sprint 7.3).
            $default = DB::table('listings')->join('agencies', 'agencies.id', '=', 'listings.agency_id')->where('listings.id', $listingId)->value('agencies.offer_require_id');
            $settings->require_id = in_array($default, ['accept', 'offer'], true);
            $settings->require_id_to_offer = $default === 'offer';
        }

        return $settings;
    }
}
