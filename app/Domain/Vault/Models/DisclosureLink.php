<?php

namespace App\Domain\Vault\Models;

use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * One buyer's private link to the documents shared with them for one listing.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $agency_id
 * @property int|null $contact_id
 * @property int|null $offer_id
 * @property string $token_hash
 * @property string $token_encrypted
 * @property string $name
 * @property string|null $email
 * @property string $mobile
 * @property Carbon|null $sent_at
 * @property Carbon|null $first_opened_at
 * @property Carbon|null $last_opened_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $expires_at
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Listing $listing
 * @property-read Contact|null $contact
 */
class DisclosureLink extends Model
{
    protected $fillable = ['listing_id', 'agency_id', 'contact_id', 'offer_id', 'token_hash', 'token_encrypted', 'name', 'email', 'mobile',
        'sent_at', 'first_opened_at', 'last_opened_at', 'revoked_at', 'expires_at', 'created_by'];

    protected $hidden = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'first_opened_at' => 'datetime', 'last_opened_at' => 'datetime', 'revoked_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /**
     * @return HasMany<DocumentShare, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(DocumentShare::class);
    }

    public function token(): string
    {
        return Crypt::decryptString($this->token_encrypted);
    }

    public function url(): string
    {
        return url('/disclosure/'.$this->token());
    }

    public function usable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', hash('sha256', $token))->first();
    }
}
