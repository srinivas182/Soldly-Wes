<?php

namespace App\Console\Commands;

use App\Domain\Geo\Address\AddressLookup;
use App\Domain\Geo\Address\AddressSuggestion;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Valuation\EstimateService;
use App\Domain\Valuation\Models\PropertyTrack;
use App\Domain\Valuation\Notifications\MonthlyEstimate;
use App\Domain\Valuation\PropertyQuery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the monthly estimate to every confirmed, active "track my property" sign-up that is due.
 */
class SendPropertyTracks extends Command
{
    protected $signature = 'soldly:tracks:send';

    protected $description = 'Send monthly price estimates for tracked properties';

    public function handle(EstimateService $estimates, AddressLookup $lookup): int
    {
        $sent = 0;

        PropertyTrack::query()->due()->with(['storefront', 'estimate'])->chunkById(100, function ($tracks) use ($estimates, $lookup, &$sent): void {
            foreach ($tracks as $track) {
                try {
                    $address = $this->address($track, $lookup);
                    if ($address === null) {
                        continue;
                    }

                    $estimate = $estimates->estimate(new PropertyQuery(
                        address: $address,
                        type: $track->property_type,
                        bedrooms: $track->bedrooms,
                        bathrooms: $track->bathrooms,
                        carSpaces: $track->car_spaces,
                    ), $track->storefront_id, $track->user_id);

                    $track->notify(new MonthlyEstimate($estimate));
                    $track->forceFill(['price_estimate_id' => $estimate->id, 'last_sent_at' => now(), 'next_send_at' => now()->addMonth()])->save();
                    $sent++;
                } catch (Throwable $e) {
                    Log::warning('Monthly estimate failed', ['track' => $track->id, 'error' => $e->getMessage()]);
                }
            }
        });

        $this->info("Sent {$sent} monthly estimates.");

        return self::SUCCESS;
    }

    private function address(PropertyTrack $track, AddressLookup $lookup): ?AddressSuggestion
    {
        $found = $track->address_ref !== null ? $lookup->find($track->address_ref) : null;
        if ($found !== null) {
            return $found;
        }

        // The provider may no longer know the reference: rebuild the address from what we stored.
        $suburb = $track->suburb_id !== null ? Suburb::query()->find($track->suburb_id) : null;
        if ($suburb === null) {
            return null;
        }

        $street = $track->estimate?->street_address;

        return new AddressSuggestion(
            label: $track->address_label,
            ref: $track->address_ref ?? 'suburb:'.$suburb->id,
            streetAddress: $street,
            suburb: $suburb->name,
            state: $suburb->state,
            postcode: $suburb->postcode,
            suburbId: $suburb->id,
        );
    }
}
