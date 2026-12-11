<?php

namespace App\Domain\Campaigns\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A print-and-letterbox partner in the Get Help marketplace (Sprint 12.5), set up by the SoldSolo team.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property list<string> $states
 * @property int $postcard_cents_per_100
 * @property int $dl_cents_per_100
 * @property int $minimum
 * @property int $turnaround_days
 * @property bool $active
 */
class LetterboxPartner extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['states' => 'array', 'active' => 'boolean'];
    }
}
