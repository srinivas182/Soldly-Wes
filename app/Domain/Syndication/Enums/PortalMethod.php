<?php

namespace App\Domain\Syndication\Enums;

enum PortalMethod: string
{
    /** REAXML file or upload (realestate.com.au and most other Australian portals). */
    case Reaxml = 'reaxml';

    /** Real-time API (Domain Listings Management API). */
    case Api = 'api';

    /** The portal pulls from the SoldSolo Listings Feed API. */
    case Feed = 'feed';
}
