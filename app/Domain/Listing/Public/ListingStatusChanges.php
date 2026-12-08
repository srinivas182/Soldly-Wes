<?php

namespace App\Domain\Listing\Public;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Sellers and agencies move a live listing on: under offer, back on the market, sold (or
 * leased) and withdrawn. The public page, sitemap and portals follow through the outbox.
 */
class ListingStatusChanges
{
    /** What each live status can move to from the dashboards. */
    private const ALLOWED = [
        'active' => ['under_offer', 'sold', 'withdrawn'],
        'under_offer' => ['active', 'sold', 'withdrawn'],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The choices to offer for a listing, as status => button label.
     *
     * @return array<string, string>
     */
    public function options(Listing $listing): array
    {
        $labels = [
            'active' => 'Back on the market',
            'under_offer' => 'Under offer',
            'sold' => $listing->listing_type === ListingType::Rental ? 'Leased' : 'Sold',
            'withdrawn' => 'Take it off the market',
        ];
        $options = [];
        foreach (self::ALLOWED[$listing->status->value] ?? [] as $next) {
            $options[$next] = $labels[$next];
        }

        return $options;
    }

    /**
     * @throws ValidationException
     */
    public function change(Listing $listing, string $next, User $by, ?int $soldPrice = null, bool $disclose = false): void
    {
        if (! array_key_exists($next, $this->options($listing))) {
            throw ValidationException::withMessages(['status' => 'This listing cannot be changed that way right now.']);
        }

        $old = $listing->status->value;
        $target = $next === 'sold' && $listing->listing_type === ListingType::Rental ? ListingStatus::Leased : ListingStatus::from($next);
        if ($target === ListingStatus::Sold) {
            $listing->sold_price = $soldPrice;
            $listing->sold_price_disclosed = $disclose && $soldPrice !== null;
        }
        $listing->moveTo($target);

        $this->audit->log('listing.status_changed', $listing, ['status' => $old], ['status' => $target->value], $by);
    }
}
