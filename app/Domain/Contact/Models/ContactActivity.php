<?php

namespace App\Domain\Contact\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A call, text, email, meeting or note an agent logged against a contact (Sprint 33.1).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $contact_id
 * @property int|null $user_id
 * @property string $kind
 * @property int|null $listing_id
 * @property int|null $move_import_id
 * @property string|null $outcome
 * @property string|null $body
 * @property Carbon $happened_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $user
 * @property-read Contact|null $contact
 */
class ContactActivity extends Model
{
    public const KINDS = ['call' => 'Call', 'sms' => 'Text', 'email' => 'Email', 'meeting' => 'Meeting', 'note' => 'Note'];

    /** History brought from an old system (Sprint 34.3): shown and used, never logged by hand. */
    public const HISTORY_KINDS = ['open_home' => 'Came to an open home (from your old system)', 'enquiry' => 'Enquired (from your old system)'];

    public const OUTCOMES = [
        'answered' => 'Spoke to them',
        'left_message' => 'Left a message',
        'no_answer' => 'No answer',
        'booked' => 'Booked a time',
        'booked_appraisal' => 'Booked an appraisal',
        'not_interested' => 'Not interested now',
        'wrong_number' => 'Wrong number',
    ];

    protected $fillable = ['agency_id', 'contact_id', 'user_id', 'kind', 'outcome', 'body', 'happened_at'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
