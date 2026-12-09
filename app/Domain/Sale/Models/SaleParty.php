<?php

namespace App\Domain\Sale\Models;

use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * A conveyancer or solicitor for the seller or the buyer, working through a private link.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $sale_id
 * @property string $side seller | buyer
 * @property string $name
 * @property string|null $firm
 * @property string $email
 * @property string|null $mobile
 * @property string|null $licence
 * @property string $token_hash
 * @property string $token_encrypted
 * @property Carbon|null $invited_at
 * @property Carbon|null $email_confirmed_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $revoked_at
 * @property string|null $request_note
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Listing $listing
 * @property-read Sale|null $sale
 */
class SaleParty extends Model
{
    protected $fillable = ['listing_id', 'sale_id', 'side', 'name', 'firm', 'email', 'mobile', 'licence', 'token_hash', 'token_encrypted',
        'invited_at', 'email_confirmed_at', 'last_seen_at', 'expires_at', 'revoked_at', 'request_note', 'created_by'];

    protected $hidden = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return ['invited_at' => 'datetime', 'email_confirmed_at' => 'datetime', 'last_seen_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function url(): string
    {
        return url('/conveyancer/'.Crypt::decryptString($this->token_encrypted));
    }

    public function usable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function label(): string
    {
        return $this->name.($this->firm !== null ? ', '.$this->firm : '');
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', hash('sha256', $token))->first();
    }
}
