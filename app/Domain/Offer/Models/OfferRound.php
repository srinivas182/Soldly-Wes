<?php

namespace App\Domain\Offer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A best-and-final round: every buyer with an open offer is asked to confirm or improve it by the
 * deadline. Sealed rounds hide the offers' terms from the seller until then.
 *
 * @property int $id
 * @property int $listing_id
 * @property Carbon $deadline
 * @property bool $sealed
 * @property string|null $message
 * @property int|null $created_by
 * @property Carbon|null $closed_at
 */
class OfferRound extends Model
{
    protected $fillable = ['listing_id', 'deadline', 'sealed', 'message', 'created_by', 'closed_at'];

    protected function casts(): array
    {
        return ['deadline' => 'datetime', 'closed_at' => 'datetime', 'sealed' => 'boolean'];
    }

    public function isRunning(): bool
    {
        return $this->closed_at === null && $this->deadline->isFuture();
    }
}
