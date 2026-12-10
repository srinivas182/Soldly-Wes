<?php

namespace App\Domain\Network\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A kind of network membership, such as member, associate or partner, with its own fee (Sprint 18.1).
 *
 * @property int $id
 * @property int $agency_id
 * @property string $name
 * @property string|null $description
 * @property int $monthly_fee_cents
 * @property int $trial_days
 * @property bool $can_list
 * @property bool $active
 * @property int $position
 */
class MembershipType extends Model
{
    protected $table = 'network_membership_types';

    protected $fillable = ['agency_id', 'name', 'description', 'monthly_fee_cents', 'trial_days', 'can_list', 'active', 'position'];

    protected function casts(): array
    {
        return ['monthly_fee_cents' => 'integer', 'trial_days' => 'integer', 'can_list' => 'boolean', 'active' => 'boolean', 'position' => 'integer'];
    }

    /** @return array{id: int, name: string, description: string|null, monthly_fee_cents: int, trial_days: int, can_list: bool, active: bool} */
    public function toPublicArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'description' => $this->description, 'monthly_fee_cents' => $this->monthly_fee_cents,
            'trial_days' => $this->trial_days, 'can_list' => $this->can_list, 'active' => $this->active];
    }
}
