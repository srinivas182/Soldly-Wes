<?php

namespace App\Domain\Contact\Models;

use App\Domain\Inbox\Models\Conversation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A person an agency (or a private seller, for their own sale) deals with: buyers, vendors and
 * others. Matched by email or mobile so one person is one record. Always queried within its
 * owner (agency_id, or owner_user_id for private sellers).
 *
 * @property int $id
 * @property int|null $agency_id
 * @property int|null $owner_user_id
 * @property int|null $agent_id
 * @property bool $private
 * @property string|null $name
 * @property string|null $email
 * @property string|null $mobile
 * @property string|null $phone
 * @property string|null $address
 * @property list<string>|null $tags
 * @property Carbon|null $first_contact_at
 * @property string $kind
 * @property string $source
 * @property string|null $notes
 * @property Carbon|null $opted_out_at
 * @property Carbon|null $sms_opted_out_at
 * @property int $engagement_score
 * @property Carbon|null $engaged_at
 * @property Carbon|null $hot_alerted_at
 * @property Carbon|null $email_bounced_at
 * @property Carbon|null $whatsapp_last_inbound_at
 * @property int|null $merged_into_id
 * @property Carbon|null $external_updated_at
 * @property Carbon|null $created_at
 */
class Contact extends Model
{
    use SoftDeletes;

    public const KINDS = ['buyer' => 'Buyer', 'vendor' => 'Vendor', 'other' => 'Other'];

    protected $fillable = ['agency_id', 'owner_user_id', 'agent_id', 'private', 'name', 'email', 'mobile', 'phone', 'address', 'kind', 'tags', 'first_contact_at', 'source', 'notes', 'opted_out_at', 'merged_into_id', 'sms_opted_out_at', 'whatsapp_last_inbound_at', 'external_updated_at'];

    protected function casts(): array
    {
        return ['private' => 'boolean', 'tags' => 'array', 'first_contact_at' => 'datetime', 'opted_out_at' => 'datetime', 'sms_opted_out_at' => 'datetime', 'engaged_at' => 'datetime', 'hot_alerted_at' => 'datetime', 'email_bounced_at' => 'datetime', 'whatsapp_last_inbound_at' => 'datetime', 'external_updated_at' => 'datetime'];
    }

    /**
     * @return HasMany<ContactConsent, $this>
     */
    public function consents(): HasMany
    {
        return $this->hasMany(ContactConsent::class);
    }

    /** Marketing needs a recorded consent that has not been withdrawn, and no opt-out. */
    public function canMarket(?string $channel = null): bool
    {
        if ($this->opted_out_at !== null) {
            return false;
        }

        return $this->consents()->where('purpose', 'marketing')->whereNull('withdrawn_at')
            ->where(fn ($q) => $q->whereNull('channel')->when($channel !== null, fn ($q) => $q->orWhere('channel', $channel)))->exists();
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function displayName(): string
    {
        return $this->name ?? $this->email ?? $this->mobile ?? 'Buyer';
    }
}
