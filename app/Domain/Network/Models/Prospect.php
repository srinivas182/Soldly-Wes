<?php

namespace App\Domain\Network\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agent the network is talking to about joining (Sprint 18.6).
 *
 * @property int $id
 * @property int $agency_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $state
 * @property string|null $current_agency
 * @property string $source referral, website, event, import, other
 * @property int|null $sponsor_member_id
 * @property string $stage lead, talking, invited, applied, joined, lost
 * @property string|null $notes
 * @property Carbon|null $next_action_at
 * @property int|null $owner_user_id
 * @property Carbon|null $invited_at
 * @property Carbon|null $created_at
 * @property-read NetworkMember|null $sponsor
 * @property-read User|null $owner
 */
class Prospect extends Model
{
    public const STAGES = ['lead' => 'New lead', 'talking' => 'Talking', 'invited' => 'Invited to apply', 'applied' => 'Applied', 'joined' => 'Joined', 'lost' => 'Not joining'];

    public const SOURCES = ['referral' => 'Referred by a member', 'website' => 'Website', 'event' => 'Event', 'import' => 'From an import', 'other' => 'Other'];

    protected $table = 'network_prospects';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['next_action_at' => 'datetime', 'invited_at' => 'datetime'];
    }

    /** @return BelongsTo<NetworkMember, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(NetworkMember::class, 'sponsor_member_id');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
