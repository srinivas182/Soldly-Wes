<?php

namespace App\Domain\Listing\Enums;

enum SaleMethod: string
{
    case PrivateTreaty = 'private_treaty';
    case OffersOver = 'offers_over';
    case Auction = 'auction';
    case ExpressionsOfInterest = 'expressions_of_interest';
    case Tender = 'tender';

    public function label(): string
    {
        return match ($this) {
            self::PrivateTreaty => 'Private treaty',
            self::OffersOver => 'Offers over',
            self::Auction => 'Auction',
            self::ExpressionsOfInterest => 'Expressions of interest',
            self::Tender => 'Tender',
        };
    }
}
