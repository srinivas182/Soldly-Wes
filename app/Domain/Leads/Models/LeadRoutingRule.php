<?php

namespace App\Domain\Leads\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One of the agency's routing rules, checked in priority order. Empty criteria match anything.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $priority
 * @property string $name
 * @property list<string>|null $sources
 * @property list<int>|null $suburb_ids
 * @property list<string>|null $property_types
 * @property int|null $min_price
 * @property int|null $max_price
 * @property list<int> $user_ids
 * @property bool $active
 */
class LeadRoutingRule extends Model
{
    protected $fillable = ['agency_id', 'priority', 'name', 'sources', 'suburb_ids', 'property_types', 'min_price', 'max_price', 'user_ids', 'active'];

    protected function casts(): array
    {
        return ['sources' => 'array', 'suburb_ids' => 'array', 'property_types' => 'array', 'user_ids' => 'array', 'active' => 'boolean', 'priority' => 'integer',
            'min_price' => 'integer', 'max_price' => 'integer'];
    }

    public function matches(LeadContext $lead): bool
    {
        return ($this->sources === null || $this->sources === [] || in_array($lead->source, $this->sources, true))
            && ($this->suburb_ids === null || $this->suburb_ids === [] || ($lead->suburbId !== null && in_array($lead->suburbId, array_map('intval', $this->suburb_ids), true)))
            && ($this->property_types === null || $this->property_types === [] || ($lead->propertyType !== null && in_array($lead->propertyType, $this->property_types, true)))
            && ($this->min_price === null || ($lead->price !== null && $lead->price >= $this->min_price))
            && ($this->max_price === null || ($lead->price !== null && $lead->price <= $this->max_price));
    }
}
