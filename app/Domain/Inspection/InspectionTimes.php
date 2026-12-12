<?php

namespace App\Domain\Inspection;

use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use Illuminate\Support\Carbon;

/** Inspection times in the property's own time zone, in plain words. */
final class InspectionTimes
{
    private const ZONES = ['WA' => 'Australia/Perth', 'SA' => 'Australia/Adelaide', 'NT' => 'Australia/Darwin', 'QLD' => 'Australia/Brisbane', 'TAS' => 'Australia/Hobart', 'VIC' => 'Australia/Melbourne', 'ACT' => 'Australia/Sydney', 'NSW' => 'Australia/Sydney'];

    public static function zone(?Listing $listing): string
    {
        return self::forState($listing?->state);
    }

    /** A state's time zone (Sydney when unknown). */
    public static function forState(?string $state): string
    {
        return self::ZONES[strtoupper((string) $state)] ?? 'Australia/Sydney';
    }

    public static function local(Carbon $at, ?Listing $listing): Carbon
    {
        return $at->copy()->setTimezone(self::zone($listing));
    }

    /** "Sat 13 Dec, 11:00–11:30am". */
    public static function label(Inspection $inspection): string
    {
        $listing = $inspection->listing;
        $start = self::local($inspection->starts_at, $listing);
        $end = self::local($inspection->ends_at, $listing);
        $startText = $start->format('a') === $end->format('a') ? $start->format('g:i') : $start->format('g:ia');

        return $start->format('D j M').', '.$startText.'–'.$end->format('g:ia');
    }

    /** The full street address for people booked in, or the suburb when the seller hides it. */
    public static function where(?Listing $listing): string
    {
        if ($listing === null) {
            return 'the property';
        }

        return $listing->display_street_address ? $listing->displayAddress() : $listing->suburb_name.' (the address will be sent to you before the inspection)';
    }
}
