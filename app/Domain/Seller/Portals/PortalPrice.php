<?php

declare(strict_types=1);

namespace App\Domain\Seller\Portals;

use Illuminate\Database\Eloquent\Model;

/**
 * One row of HQ's price table for extra portals (Sprint 71.3). Empty bounds mean "any": a row with no postcodes covers
 * all of Australia, a row with no package covers every package. Amounts are before GST.
 *
 * @property int $id
 * @property string $portal_key
 * @property int|null $postcode_from
 * @property int|null $postcode_to
 * @property int|null $price_from
 * @property int|null $price_to
 * @property string|null $package_slug
 * @property int $amount_cents
 * @property string|null $note
 */
class PortalPrice extends Model
{
    protected $fillable = ['portal_key', 'postcode_from', 'postcode_to', 'price_from', 'price_to', 'package_slug', 'amount_cents', 'note'];

    protected function casts(): array
    {
        return [
            'postcode_from' => 'integer', 'postcode_to' => 'integer', 'price_from' => 'integer', 'price_to' => 'integer', 'amount_cents' => 'integer',
        ];
    }

    /** How many of its bounds the row sets: the most specific matching row wins. */
    public function specificity(): int
    {
        return (int) ($this->postcode_from !== null || $this->postcode_to !== null) + (int) ($this->price_from !== null || $this->price_to !== null) + (int) ($this->package_slug !== null);
    }
}
