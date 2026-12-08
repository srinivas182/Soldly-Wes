<?php

namespace App\Domain\Syndication\Models;

use App\Domain\Syndication\Enums\PortalMethod;
use Illuminate\Database\Eloquent\Model;

/**
 * A property portal Soldly can publish to (realestate.com.au, Domain, Homely and others).
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property PortalMethod $method
 * @property string|null $website
 * @property bool $is_active
 * @property int $sort_order
 * @property array<string, mixed>|null $settings
 */
class Portal extends Model
{
    protected $fillable = ['key', 'name', 'method', 'website', 'is_active', 'sort_order', 'settings'];

    protected function casts(): array
    {
        return [
            'method' => PortalMethod::class,
            'is_active' => 'boolean',
            'settings' => 'array',
        ];
    }
}
