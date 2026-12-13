<?php

namespace App\Domain\Booking;

use App\Domain\Contact\Models\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A call, video call or appraisal a visitor booked with an agent (Sprint 33.3).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property int $contact_id
 * @property int|null $conversation_id
 * @property int|null $pipeline_deal_id
 * @property int|null $appraisal_id
 * @property string $kind
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string|null $address
 * @property string|null $notes
 * @property string $status
 * @property string $token
 * @property string $source
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by
 * @property Carbon|null $reminded_day_at
 * @property Carbon|null $reminded_soon_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $agent
 * @property-read Contact $contact
 */
class Booking extends Model
{
    public const KINDS = ['call' => 'Phone call', 'video' => 'Video call', 'appraisal' => 'Appraisal at your home'];

    /** Minutes each kind takes. */
    public const MINUTES = ['call' => 15, 'video' => 30, 'appraisal' => 45];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime', 'reminded_day_at' => 'datetime', 'reminded_soon_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function label(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }

    public function when(?string $tz = null): string
    {
        return $this->starts_at->copy()->setTimezone($tz ?? 'Australia/Sydney')->format('l j F, g:ia');
    }
}
