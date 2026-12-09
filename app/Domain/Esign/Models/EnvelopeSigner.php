<?php

namespace App\Domain\Esign\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * One person who signs an envelope, in their turn.
 *
 * @property int $id
 * @property int $envelope_id
 * @property int $position
 * @property string $role buyer | seller | vendor | agent | other
 * @property string $name
 * @property string $email
 * @property string $mobile
 * @property int|null $contact_id
 * @property string $token_hash
 * @property string $token_encrypted
 * @property Carbon|null $notified_at
 * @property Carbon|null $mobile_verified_at
 * @property Carbon|null $viewed_at
 * @property Carbon|null $consented_at
 * @property string|null $consent_text
 * @property Carbon|null $signed_at
 * @property string|null $signature_type
 * @property string|null $signature_text
 * @property string|null $signature_image
 * @property string|null $document_sha256
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon|null $declined_at
 * @property string|null $decline_reason
 * @property int $reminders
 * @property Carbon|null $reminded_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Envelope $envelope
 */
class EnvelopeSigner extends Model
{
    public const ROLES = ['buyer' => 'Buyer', 'seller' => 'Seller', 'vendor' => 'Vendor', 'agent' => 'Agent', 'other' => 'Signer'];

    protected $fillable = ['envelope_id', 'position', 'role', 'name', 'email', 'mobile', 'contact_id', 'token_hash', 'token_encrypted', 'notified_at',
        'mobile_verified_at', 'viewed_at', 'consented_at', 'consent_text', 'signed_at', 'signature_type', 'signature_text', 'signature_image',
        'document_sha256', 'ip', 'user_agent', 'declined_at', 'decline_reason', 'reminders', 'reminded_at'];

    protected $hidden = ['token_hash', 'token_encrypted', 'signature_image'];

    protected function casts(): array
    {
        return ['notified_at' => 'datetime', 'mobile_verified_at' => 'datetime', 'viewed_at' => 'datetime', 'consented_at' => 'datetime',
            'signed_at' => 'datetime', 'declined_at' => 'datetime', 'reminded_at' => 'datetime', 'position' => 'integer', 'reminders' => 'integer'];
    }

    /**
     * @return BelongsTo<Envelope, $this>
     */
    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class);
    }

    public function url(): string
    {
        return url('/sign/'.Crypt::decryptString($this->token_encrypted));
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? 'Signer';
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', hash('sha256', $token))->first();
    }
}
