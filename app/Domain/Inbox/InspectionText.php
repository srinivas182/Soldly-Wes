<?php

namespace App\Domain\Inbox;

use App\Domain\Inspection\InspectionTimes;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;

/** The sentence about upcoming open homes used in replies and by the buyer assistant. */
class InspectionText
{
    public function next(?Listing $listing): string
    {
        if ($listing === null) {
            return '';
        }
        $times = Inspection::query()->with('listing')->where('listing_id', $listing->id)->where('type', InspectionType::OpenHome->value)->upcoming()->limit(3)->get();
        if ($times->isEmpty()) {
            return 'There are no open homes booked yet, but I can arrange a private inspection.';
        }

        return 'Open homes: '.$times->map(fn (Inspection $i) => InspectionTimes::label($i))->implode('; ').'. You can book a place on the listing page.';
    }
}
