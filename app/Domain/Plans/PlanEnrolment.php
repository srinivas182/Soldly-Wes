<?php

namespace App\Domain\Plans;

use App\Domain\Contact\Models\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One person going through a plan (Sprint 33.4).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $follow_up_plan_id
 * @property int $contact_id
 * @property int|null $agent_id
 * @property int|null $listing_id
 * @property int|null $pipeline_deal_id
 * @property int $step
 * @property Carbon|null $next_at
 * @property string $status
 * @property string|null $stop_reason
 * @property Carbon $started_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read FollowUpPlan $plan
 * @property-read Contact $contact
 */
class PlanEnrolment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['next_at' => 'datetime', 'started_at' => 'datetime'];
    }

    /** @return BelongsTo<FollowUpPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(FollowUpPlan::class, 'follow_up_plan_id');
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
