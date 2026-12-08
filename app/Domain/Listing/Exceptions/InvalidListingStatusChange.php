<?php

namespace App\Domain\Listing\Exceptions;

use App\Domain\Listing\Enums\ListingStatus;
use DomainException;

class InvalidListingStatusChange extends DomainException
{
    public static function from(ListingStatus $current, ListingStatus $next): self
    {
        return new self("A listing that is \"{$current->label()}\" cannot be changed to \"{$next->label()}\".");
    }
}
