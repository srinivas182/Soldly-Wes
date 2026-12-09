<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Marketing\Templates\Layout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An elastic template (Sprint 12.2): Soldly's built-ins and library designs, an agency's own
 * copies, and designers' templates (Sprint 12.3).
 *
 * @property int $id
 * @property string $owner soldly, agency or designer
 * @property int|null $agency_id
 * @property int|null $designer_id
 * @property int|null $parent_id
 * @property string|null $key built-in templates only
 * @property string $kind
 * @property string $name
 * @property string|null $description
 * @property string|null $style
 * @property array<string, mixed> $layout
 * @property string $status
 * @property int $price_cents
 * @property int $version
 * @property bool $locked
 * @property int|null $updated_by
 * @property Carbon|null $updated_at
 */
class MarketingTemplate extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'published', 'price_cents' => 0, 'version' => 1, 'locked' => false];

    protected function casts(): array
    {
        return ['layout' => 'array', 'locked' => 'boolean', 'price_cents' => 'integer', 'version' => 'integer'];
    }

    public function options(): Layout
    {
        return Layout::fromArray($this->kind, $this->layout);
    }

    public function isBuiltIn(): bool
    {
        return $this->key !== null;
    }
}
