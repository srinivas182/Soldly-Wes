<?php

namespace App\Domain\Sale\Results;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Sale\Models\Sale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A review of a verified sale (Sprint 17.2), from the seller or the buyer, of the agency that sold
 * the home (or SoldSolo, for private sales). Only moderation removes a live review; complaints stay up.
 *
 * @property int $id
 * @property int $sale_id
 * @property int $listing_id
 * @property int|null $agency_id
 * @property string $role seller or buyer
 * @property int|null $user_id
 * @property int|null $contact_id
 * @property string $email
 * @property string $name
 * @property string $status requested, live or removed
 * @property int|null $rating
 * @property string|null $text
 * @property string $token_hash
 * @property Carbon|null $requested_at
 * @property Carbon|null $reminded_at
 * @property Carbon|null $submitted_at
 * @property string|null $reply
 * @property Carbon|null $replied_at
 * @property int|null $replied_by
 * @property string|null $report_reason
 * @property Carbon|null $reported_at
 * @property string|null $removed_reason
 * @property Carbon|null $removed_at
 * @property int|null $removed_by
 * @property-read Sale $sale
 * @property-read Listing|null $listing
 * @property-read Agency|null $agency
 */
class SaleReview extends Model
{
    protected $fillable = ['sale_id', 'listing_id', 'agency_id', 'role', 'user_id', 'contact_id', 'email', 'name', 'status', 'rating', 'text', 'token_hash',
        'requested_at', 'reminded_at', 'submitted_at', 'reply', 'replied_at', 'replied_by', 'report_reason', 'reported_at', 'removed_reason', 'removed_at', 'removed_by'];

    protected $hidden = ['token_hash', 'email'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'requested_at' => 'datetime', 'reminded_at' => 'datetime', 'submitted_at' => 'datetime', 'replied_at' => 'datetime',
            'reported_at' => 'datetime', 'removed_at' => 'datetime'];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** First name and initial: "Sam S." */
    public function displayName(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $first = Str::ucfirst((string) ($parts[0] ?? ''));
        $last = count($parts) > 1 ? Str::upper(Str::substr((string) end($parts), 0, 1)).'.' : '';

        return trim($first.' '.$last) ?: 'Verified '.$this->role;
    }

    /** @return array{id: int, rating: int, text: string|null, name: string, role: string, suburb: string|null, at: string|null, reply: string|null, replied_at: string|null, verified: bool} */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'rating' => (int) $this->rating,
            'text' => $this->text,
            'name' => $this->displayName(),
            'role' => $this->role === 'buyer' ? 'Buyer' : 'Seller',
            'suburb' => $this->listing?->suburb_name,
            'at' => $this->submitted_at?->toIso8601String(),
            'reply' => $this->reply,
            'replied_at' => $this->replied_at?->toIso8601String(),
            'verified' => true,
        ];
    }
}
