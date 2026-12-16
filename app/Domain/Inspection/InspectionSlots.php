<?php

namespace App\Domain\Inspection;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\PackageServices;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Inspection times the seller can manage, and private times offered as bookable slots (Sprint 47.1).
 *
 * A window (say Sat 9:00–12:00) is cut into slots of 15–45 minutes with an optional gap, each a
 * private inspection for one buyer: the first booking takes it and the others stay open. Open homes
 * stay group times, unlimited unless capped.
 */
class InspectionSlots
{
    public const LENGTHS = [15, 20, 30, 45];

    public const GAPS = [0, 5, 10];

    public const MAX_SLOTS = 24;

    public function __construct(private readonly Inspections $inspections) {}

    /** Private sellers always manage their own times; on agency listings the agency decides. */
    public function sellerManages(Listing $listing): bool
    {
        if ($listing->agency_id === null) {
            return true;
        }
        if ($listing->seller_manages_inspections !== null) {
            return $listing->seller_manages_inspections;
        }
        // Sprint 15C.3: when the package has the agent hosting inspections, the agency runs the times.
        $package = $listing->seller_package_id !== null ? SellerPackage::query()->find($listing->seller_package_id) : null;
        if ($package !== null && PackageServices::agentRunsInspections($package)) {
            return false;
        }

        return (bool) (Agency::query()->whereKey($listing->agency_id)->value('seller_manages_inspections') ?? true);
    }

    /**
     * Offer private times from a window. Slots that clash with another time on the listing are left
     * out. Returns the slots made.
     *
     * @return list<Inspection>
     */
    public function offer(Listing $listing, Carbon $from, Carbon $to, int $minutes, int $gap, User $host, bool $bySeller = false): array
    {
        if (! in_array($minutes, self::LENGTHS, true) || ! in_array($gap, self::GAPS, true)) {
            throw ValidationException::withMessages(['minutes' => 'Choose a slot length of 15, 20, 30 or 45 minutes.']);
        }
        if ($from->isPast() || $to->lte($from->copy()->addMinutes($minutes - 1))) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a future window long enough for one slot.']);
        }
        $taken = Inspection::query()->where('listing_id', $listing->id)->whereNull('cancelled_at')
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)->get(['starts_at', 'ends_at']);
        $key = Str::lower(Str::random(12));
        $made = [];
        for ($start = $from->copy(); $start->copy()->addMinutes($minutes)->lte($to) && count($made) < self::MAX_SLOTS; $start->addMinutes($minutes + $gap)) {
            $end = $start->copy()->addMinutes($minutes);
            if ($taken->contains(fn (Inspection $i) => $i->starts_at->lt($end) && $i->ends_at->gt($start))) {
                continue;
            }
            $slot = $this->inspections->schedule($listing, ['starts_at' => $start->copy(), 'ends_at' => $end, 'type' => InspectionType::Private, 'capacity' => 1], $host, $bySeller);
            $slot->forceFill(['bookable' => true, 'window_key' => $key])->save();
            $made[] = $slot;
        }
        if ($made === []) {
            throw ValidationException::withMessages(['starts_at' => 'Those times clash with inspections already set. Choose another window.']);
        }

        return $made;
    }

    /** Take the free slots of a window off the listing; booked slots stay. Returns how many were removed. */
    public function withdraw(Listing $listing, string $window, User $by): int
    {
        $free = Inspection::query()->where('listing_id', $listing->id)->where('window_key', $window)->where('bookable', true)
            ->whereNull('cancelled_at')->where('starts_at', '>', now())->get()->filter(fn (Inspection $i) => $i->placesLeft() === 1);
        foreach ($free as $slot) {
            $this->inspections->cancel($slot, $by);
        }

        return $free->count();
    }
}
