<?php

namespace App\Domain\Listing\Enums;

enum MediaType: string
{
    case Photo = 'photo';
    case FloorPlan = 'floor_plan';
    case Video = 'video';
    case VirtualTour = 'virtual_tour';
    case Document = 'document';
}
