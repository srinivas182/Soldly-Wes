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
 * @property array{soldly_views: int, soldly_enquiries: int, portal_enquiries: int, portals: list<array{portal: string, views: int}>, inspections: int, attendees: int, offers: int, buyers: int, campaign_reach?: int, campaign_emails?: int, ad_reach?: int, ad_clicks?: int, ad_enquiries?: int} $figures
 * @property string $suggestion
 * @property Carbon|null $sent_at
 * @property string|null $agent_note
 * @property list<string>|null $sent_to
 */
class SellerReport extends Model
{
    protected $fillable = ['listing_id', 'week_starting', 'figures', 'suggestion'];

    protected function casts(): array
    {
        return ['week_starting' => 'date', 'figures' => 'array', 'sent_at' => 'datetime', 'sent_to' => 'array'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDisplay(): array
    {
        return ['week' => 'Week of '.$this->week_starting->format('j F'), ...$this->figures, 'suggestion' => $this->suggestion, 'note' => $this->agent_note];
    }
}
