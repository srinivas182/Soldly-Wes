<?php

namespace App\Domain\Agency\Models;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Shared\Audit\Auditable;
use App\Domain\Shared\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $agency_id
 * @property string $name
 * @property string|null $street_address
 * @property int|null $suburb_id
 * @property string|null $phone
 * @property string|null $email
 * @property bool $is_head_office
 */
class Office extends Model
{
    use Auditable, BelongsToAgency;

    protected $fillable = ['agency_id', 'name', 'street_address', 'suburb_id', 'phone', 'email', 'is_head_office'];

    protected function casts(): array
    {
        return ['is_head_office' => 'boolean'];
    }

    /**
     * @return BelongsTo<Suburb, $this>
     */
    public function suburb(): BelongsTo
    {
        return $this->belongsTo(Suburb::class);
    }
}
