<?php

namespace App\Domain\Listing\Enums;

enum InspectionType: string
{
    case OpenHome = 'open_home';
    case Private = 'private';
}
