<?php

namespace App\Domain\Verification\Models;

use App\Domain\Offer\Models\Offer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A lender's pre-approval letter or proof of funds, read for the badge. The file itself is deleted
 * after 90 days (or sooner if the buyer asks); the badge goes when the pre-approval expires.
 *
 * @property int $id
 * @property int $offer_id
 * @property string|null $mobile_hash
 * @property string|null $email_hash
 * @property string $kind preapproval or funds
 * @property string $status reading, read or unreadable
 * @property string|null $lender
 * @property int|null $amount_cents
 * @property Carbon|null $expires_on
 * @property string|null $name_on_letter
 * @property bool|null $name_matches
 * @property bool $share_amount
 * @property string|null $path
 * @property string|null $mime
 * @property Carbon|null $file_deleted_at
 * @property Carbon $created_at
 * @property-read Offer|null $offer
 */
class FinanceProof extends Model
{
    protected $fillable = ['offer_id', 'mobile_hash', 'email_hash', 'kind', 'status', 'lender', 'amount_cents', 'expires_on', 'name_on_letter', 'name_matches',
        'share_amount', 'path', 'mime', 'file_deleted_at'];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'file_deleted_at' => 'datetime', 'share_amount' => 'boolean', 'name_matches' => 'boolean', 'amount_cents' => 'integer'];
    }

    /**
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function current(): bool
    {
        return $this->status === 'read' && $this->name_matches !== false && ($this->expires_on === null || ! $this->expires_on->isPast());
    }

    /** Exactly what was checked, for the seller. */
    public function badge(?int $offerPriceCents): ?string
    {
        if (! $this->current()) {
            return null;
        }
        $what = $this->kind === 'funds' ? 'Proof of funds seen' : 'Pre-approval letter seen';
        $parts = [$this->lender];
        if ($this->amount_cents !== null) {
            if ($this->share_amount) {
                $parts[] = ($this->kind === 'funds' ? '' : 'up to ').'$'.number_format(intdiv($this->amount_cents, 100));
            } elseif ($offerPriceCents !== null && $this->amount_cents >= $offerPriceCents) {
                $parts[] = 'covers this offer';
            }
        }
        if ($this->expires_on !== null) {
            $parts[] = 'expires '.$this->expires_on->format('j M');
        }
        $source = $this->kind === 'funds' ? 'Not confirmed with the bank.' : 'Not confirmed with the lender.';

        return trim($what.': '.implode(', ', array_filter($parts)).'. '.$source);
    }
}
