<?php

namespace App\Domain\Site;

use Illuminate\Support\Facades\Route;

/**
 * Main-site pages that exist yet (Sprint 29). The menu, footer and home page link to a page only
 * once its route is built, so no link ever leads nowhere while the sprint is under way.
 */
class MainSiteNav
{
    /** Page key => route name. */
    public const PAGES = [
        'agents' => 'main.agents',
        'sell' => 'main.sell',
        'websites' => 'main.websites',
        'pricing' => 'main.pricing',
        'join' => 'main.join',
        'rent-privately' => 'main.rent.privately',
    ];

    /**
     * @return list<string>
     */
    public static function available(): array
    {
        return array_keys(array_filter(self::PAGES, fn (string $route) => Route::has($route)));
    }
}
