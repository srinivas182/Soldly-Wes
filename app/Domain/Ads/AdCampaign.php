<?php

namespace App\Domain\Ads;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A paid ad (Sprint 33.8): a listing's "more buyers" ad or an agent's "more appraisal requests" ad.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property int|null $listing_id
 * @property string $goal
 * @property string $token
 * @property list<string> $platforms
 * @property int $budget_cents
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string $status
 * @property bool $test_mode
 * @property string $account
 * @property array{headline?: string, text?: string, description?: string, long_headline?: string, images?: array<string, string>} $creative
 * @property array{suburbs?: list<int>, radius_km?: int, retarget?: bool, contacts?: bool, centre?: array{lat: float, lng: float}|null, place?: string} $audience
 * @property array<string, array<string, string>>|null $external
 * @property string $margin_percent
 * @property array{reach?: int, impressions?: int, clicks?: int, spend_cents?: int}|null $results
 * @property int $landed
 * @property int $enquiries
 * @property int $bookings
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $error
 * @property Carbon|null $synced_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class AdCampaign extends Model
{
    public const GOALS = ['buyers' => 'More buyers for this listing', 'appraisals' => 'More appraisal requests for me'];

    public const PLATFORMS = ['meta' => 'Facebook and Instagram', 'google' => 'Google'];

    public const STATUSES = ['draft' => 'Draft', 'waiting' => 'Waiting for approval', 'live' => 'Running', 'paused' => 'Paused', 'ended' => 'Ended', 'rejected' => 'Sent back', 'failed' => 'Couldn’t start'];

    /** Smallest daily budget the platforms accept, in cents. */
    public const MIN_DAILY_CENTS = 500;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['platforms' => 'array', 'creative' => 'array', 'audience' => 'array', 'external' => 'array', 'results' => 'array', 'test_mode' => 'boolean',
            'starts_on' => 'date', 'ends_on' => 'date', 'approved_at' => 'datetime', 'synced_at' => 'datetime'];
    }

    public function days(): int
    {
        return max(1, (int) $this->starts_on->diffInDays($this->ends_on) + 1);
    }

    public function dailyCents(): int
    {
        return intdiv($this->budget_cents, $this->days());
    }

    /** What the agency pays: platform spend plus Soldly's margin (nothing extra on their own accounts). */
    public function chargeCents(int $spendCents): int
    {
        return $this->account === 'own' ? 0 : $spendCents + (int) round($spendCents * (float) $this->margin_percent / 100);
    }
}
