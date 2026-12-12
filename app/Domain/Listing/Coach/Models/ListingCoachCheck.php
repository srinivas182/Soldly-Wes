<?php

namespace App\Domain\Listing\Coach\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One weekly check by the price and speed coach (Sprint 16.1).
 *
 * @property int $id
 * @property int $listing_id
 * @property Carbon $week_starting
 * @property string $recommendation
 * @property string $headline
 * @property list<string> $reasons
 * @property array<string, mixed> $figures
 * @property array<string, mixed> $benchmark
 * @property Carbon|null $sent_at
 * @property Carbon|null $created_at
 */
class ListingCoachCheck extends Model
{
    public const RECOMMENDATIONS = [
        'answer_offers' => 'Answer your offers',
        'hold' => 'Hold steady',
        'under_offer' => 'Under offer',
        'review_price' => 'Review your price',
        'refresh_listing' => 'Refresh your listing',
        'add_inspections' => 'Add inspection times',
        'get_help' => 'Get help to sell',
    ];

    protected $fillable = ['listing_id', 'week_starting', 'recommendation', 'headline', 'reasons', 'figures', 'benchmark', 'alert', 'sent_at'];

    protected function casts(): array
    {
        return ['week_starting' => 'date', 'reasons' => 'array', 'figures' => 'array', 'benchmark' => 'array', 'sent_at' => 'datetime'];
    }

    /** @return array<string, mixed> */
    public function toDisplay(): array
    {
        return [
            'recommendation' => $this->recommendation,
            'label' => self::RECOMMENDATIONS[$this->recommendation] ?? $this->recommendation,
            'headline' => $this->headline,
            'reasons' => $this->reasons,
            'figures' => $this->figures,
            'benchmark' => $this->benchmark,
            'checked_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
