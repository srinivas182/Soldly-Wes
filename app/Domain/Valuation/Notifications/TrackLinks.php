<?php

namespace App\Domain\Valuation\Notifications;

use App\Domain\Valuation\Models\PropertyTrack;

/**
 * Links in property-tracking emails, on the storefront the owner signed up on. The random
 * token in each link is the secret.
 */
final class TrackLinks
{
    public static function confirm(PropertyTrack $track): string
    {
        return self::base($track).'/track/'.$track->token.'/confirm';
    }

    public static function stop(PropertyTrack $track): string
    {
        return self::base($track).'/track/'.$track->token.'/stop';
    }

    private static function base(PropertyTrack $track): string
    {
        return rtrim($track->storefront?->url() ?? (string) config('app.url'), '/');
    }
}
