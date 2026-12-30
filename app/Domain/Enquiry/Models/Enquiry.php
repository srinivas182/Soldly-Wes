<?php

namespace App\Domain\Enquiry\Models;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Leads\BuyerScores;
use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\HqLeadCopies;
use App\Domain\Shared\Tenancy\BelongsToAgency;
use App\Models\User;
use Database\Factories\EnquiryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A buyer or tenant enquiry from any channel.
 *
 * @property int $id
 * @property int|null $listing_id
 * @property int|null $agency_id
 * @property int|null $buyer_id
 * @property int|null $assigned_to
 * @property EnquirySource $source
 * @property EnquiryStatus $status
 * @property string|null $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $message
 * @property string|null $external_id
 * @property string|null $source_detail the partner's or widget's name (Sprint 13.2)
 * @property array<string, mixed>|null $meta
 * @property Carbon $received_at
 * @property Carbon|null $first_replied_at
 * @property Carbon|null $seller_reminded_at a private seller was told a buyer is waiting (Sprint 69.7)
 * @property int|null $score likelihood to buy, 0–100 (Sprint 47.3)
 * @property string|null $score_band hot, warm or cold
 * @property list<array{key: string, label: string, points: int}>|null $score_reasons
 * @property Carbon|null $scored_at
 */
class Enquiry extends Model
{
    /** @use HasFactory<EnquiryFactory> */
    use BelongsToAgency, HasFactory;

    /** Every listing enquiry gets its likelihood score as it arrives (Sprint 47.4). */
    protected static function booted(): void
    {
        static::created(function (Enquiry $enquiry): void {
            if ($enquiry->listing_id !== null) {
                app(BuyerScores::class)->rescore($enquiry);
                // HQ's copy of a lead on a private listing (Sprint 70.8); the seller still gets and answers it.
                app(HqLeadCopies::class)->send($enquiry);
            }
        });
    }

    protected $fillable = [
        'listing_id', 'agency_id', 'buyer_id', 'assigned_to', 'source', 'status', 'name', 'email', 'phone',
        'message', 'external_id', 'meta', 'received_at', 'first_replied_at', 'seller_reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'source' => EnquirySource::class,
            'status' => EnquiryStatus::class,
            'meta' => 'array',
            'received_at' => 'datetime',
            'first_replied_at' => 'datetime',
            'seller_reminded_at' => 'datetime',
            'score' => 'integer',
            'score_reasons' => 'array',
            'scored_at' => 'datetime',
        ];
    }

    protected static function newFactory(): EnquiryFactory
    {
        return EnquiryFactory::new();
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** Minutes from receiving the enquiry to the first reply, if replied. */
    public function responseMinutes(): ?int
    {
        return $this->first_replied_at === null ? null : (int) $this->received_at->diffInMinutes($this->first_replied_at);
    }
}
