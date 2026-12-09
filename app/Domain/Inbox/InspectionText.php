<?php

namespace App\Domain\Inbox;

use App\Domain\Listing\Models\Listing;

/** The sentence about upcoming inspection times used in replies (filled in by Sprint 6.3). */
class InspectionText
{
    public function next(?Listing $listing): string
    {
        return '';
    }
}
