<?php

namespace App\Domain\Network\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A buyer's reservation of a lot, made by a network agent (Sprint 18.4). Deposits are paid to the
 * trust account or the developer's solicitor, never through SoldSolo.
 *
 * @property int $id
 * @property int $project_id
 * @property int $lot_id
 * @property int $agent_user_id
 * @property string $buyer_name
 * @property string $buyer_email
 * @property string|null $buyer_phone
 * @property string|null $buyer_solicitor
 * @property bool $foreign_buyer
 * @property string|null $notes
 * @property int $price_cents
 * @property int $commission_cents
 * @property string $status requested, accepted, declined, exchanged, settled, cancelled
 * @property string|null $decline_reason
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $exchanged_at
 * @property Carbon|null $settled_at
 * @property int|null $deal_id
 * @property Carbon $created_at
 * @property-read Project $project
 * @property-read Lot $lot
 * @property-read User $agent
 */
class Reservation extends Model
{
    protected $table = 'project_reservations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['foreign_buyer' => 'boolean', 'decided_at' => 'datetime', 'exchanged_at' => 'datetime', 'settled_at' => 'datetime', 'price_cents' => 'integer', 'commission_cents' => 'integer'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_user_id');
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'id' => $this->id, 'lot' => $this->lot->lot_number, 'agent' => $this->agent->name, 'buyer' => $this->buyer_name, 'buyer_email' => $this->buyer_email,
            'buyer_phone' => $this->buyer_phone, 'solicitor' => $this->buyer_solicitor, 'foreign_buyer' => $this->foreign_buyer, 'notes' => $this->notes,
            'price_cents' => $this->price_cents, 'commission_cents' => $this->commission_cents, 'status' => $this->status, 'decline_reason' => $this->decline_reason,
            'at' => $this->created_at->toIso8601String(), 'exchanged_at' => $this->exchanged_at?->toIso8601String(), 'settled_at' => $this->settled_at?->toIso8601String(),
        ];
    }
}
