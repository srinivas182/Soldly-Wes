<?php

namespace App\Domain\Marketplace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A week of a private seller's listing in numbers.
 *
 * @property int $id
 * @property int $listing_id
 * @property Carbon $week_starting
 * @property array{soldly_views: int, soldly_enquiries: int, portal_enquiries: int, portals: list<array{portal: string, views: int}>, inspections: int, attendees: int, offers: int, buyers: int} $figures
 * @property string $suggestion
 * @property Carbon|null $sent_at
 */
class SellerReport extends Model
{
    protected $fillable = ['listing_id', 'week_starting', 'figures', 'suggestion'];

    protected function casts(): array
    {
        return ['week_starting' => 'date', 'figures' => 'array', 'sent_at' => 'datetime'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDisplay(): array
    {
        return ['week' => 'Week of '.$this->week_starting->format('j F'), ...$this->figures, 'suggestion' => $this->suggestion];
    }
}
