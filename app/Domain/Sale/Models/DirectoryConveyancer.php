<?php

namespace App\Domain\Sale\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A conveyancer in the "Find a conveyancer" directory, managed by the SoldSolo team. Any referral
 * fee is shown to sellers (Sprint 8 decision 3).
 *
 * @property int $id
 * @property string $name
 * @property string $firm
 * @property list<string> $states
 * @property string $email
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $referral_note
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class DirectoryConveyancer extends Model
{
    protected $fillable = ['name', 'firm', 'states', 'email', 'phone', 'website', 'referral_note', 'is_active'];

    protected function casts(): array
    {
        return ['states' => 'array', 'is_active' => 'boolean'];
    }
}
