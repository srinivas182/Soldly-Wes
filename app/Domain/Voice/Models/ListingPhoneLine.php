<?php

namespace App\Domain\Voice\Models;

use App\Domain\Contact\Phone;
use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A listing's AI-answered phone line (Sprint 16.2).
 *
 * @property int $id
 * @property int $listing_id
 * @property string $kind dedicated or shared
 * @property string $number E.164
 * @property string|null $code
 * @property string|null $twilio_sid
 * @property string $status active, off or released
 * @property int $seconds_used
 * @property int $minutes_limit
 * @property bool $transfer_enabled
 * @property string|null $transfer_to
 * @property array{from?: string, to?: string, days?: list<int>}|null $transfer_hours
 * @property Carbon|null $closed_at
 * @property string $mode assistant (the AI answers) or private (put through to the seller first, Sprint 71.5)
 * @property int $forwarded_seconds
 * @property int $texts_used
 * @property int|null $texts_limit
 * @property Carbon|null $period_starts_at
 * @property Carbon|null $limit_told_at the seller was told this month's minutes or texts ran out (Sprint 71.11)
 * @property string|null $last_buyer E.164: where the seller's text replies go
 * @property string $provider twilio or plivo (Sprint 73.1)
 * @property bool $forward_texts buyer texts also go to the seller's phone (Sprint 73.2; otherwise the inbox only)
 * @property int $texts_in
 * @property int $texts_out
 * @property-read Listing|null $listing
 */
class ListingPhoneLine extends Model
{
    protected $fillable = ['listing_id', 'kind', 'number', 'code', 'twilio_sid', 'status', 'seconds_used', 'minutes_limit', 'transfer_enabled', 'transfer_to', 'transfer_hours', 'closed_at', 'mode', 'forwarded_seconds', 'texts_used', 'texts_limit', 'period_starts_at', 'last_buyer', 'limit_told_at', 'provider', 'forward_texts', 'texts_in', 'texts_out'];

    protected function casts(): array
    {
        return ['transfer_enabled' => 'boolean', 'transfer_hours' => 'array', 'closed_at' => 'datetime', 'seconds_used' => 'integer', 'minutes_limit' => 'integer', 'forwarded_seconds' => 'integer', 'texts_used' => 'integer', 'texts_limit' => 'integer', 'period_starts_at' => 'datetime', 'limit_told_at' => 'datetime', 'forward_texts' => 'boolean', 'texts_in' => 'integer', 'texts_out' => 'integer'];
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    public function minutesLeft(): int
    {
        return max(0, $this->minutes_limit - intdiv($this->seconds_used, 60));
    }

    /** How the number is shown to buyers. */
    public function display(): string
    {
        return (string) Phone::display($this->number).($this->code !== null ? ", code {$this->code}" : '');
    }

    /** Whether a live call may be put through right now, in the listing's own time zone. */
    public function canTransferNow(?Carbon $now = null): bool
    {
        if (! $this->transfer_enabled || $this->transfer_to === null) {
            return false;
        }
        $zone = (string) (config('sale.timezones.'.strtoupper((string) $this->listing?->state)) ?? 'Australia/Sydney');
        $now = ($now ?? now())->copy()->timezone($zone);
        $hours = $this->transfer_hours ?? [];
        $days = $hours['days'] ?? [1, 2, 3, 4, 5, 6, 7];
        $time = $now->format('H:i');

        return in_array($now->isoWeekday(), $days, true) && $time >= ($hours['from'] ?? '09:00') && $time < ($hours['to'] ?? '18:00');
    }
}
