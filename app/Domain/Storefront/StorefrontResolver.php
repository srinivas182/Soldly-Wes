<?php

namespace App\Domain\Storefront;

use App\Domain\Storefront\Domains\StorefrontDomain;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Support\Str;

/**
 * Works out which site a host name belongs to.
 *
 * - The platform domain (and its www.) is SoldSolo for agencies.
 * - The house domain is SoldSolo's own storefront.
 * - <slug>.<storefront base domain> is that storefront.
 * - The developers domain is the developer portal.
 * - Any other host is matched against storefronts' own domains.
 */
class StorefrontResolver
{
    public const PLATFORM = 'platform';

    /** The developer portal (Sprint 13.1), on its own host with its own sign-in. */
    public const DEVELOPERS = 'developers';

    /**
     * @return Storefront|self::PLATFORM|self::DEVELOPERS|null null when the host is unknown
     */
    public function resolve(string $host): Storefront|string|null
    {
        $host = Str::lower(rtrim($host, '.'));
        $bare = Str::startsWith($host, 'www.') ? Str::after($host, 'www.') : $host;

        if (in_array($bare, $this->platformHosts(), true)) {
            return self::PLATFORM;
        }

        $developers = Str::lower((string) config('soldly.domains.developers'));
        if ($developers !== '' && $bare === $developers) {
            return self::DEVELOPERS;
        }

        $house = Str::lower((string) config('soldly.domains.house'));
        if ($house !== '' && $bare === $house) {
            return Storefront::query()->where('is_house', true)->first();
        }

        $base = Str::lower((string) config('soldly.domains.storefront_base'));
        if ($base !== '' && Str::endsWith($bare, '.'.$base)) {
            $slug = Str::beforeLast($bare, '.'.$base);
            if (! str_contains($slug, '.')) {
                return Storefront::query()->where('slug', $slug)->first();
            }
        }

        // Agencies' own domains (Sprint 12.4), exactly as connected (bare or www).
        $own = StorefrontDomain::query()->where('host', $host)->whereIn('status', ['active', 'failing'])->value('storefront_id');
        if ($own !== null) {
            return Storefront::query()->whereKey((int) $own)->first();
        }

        return Storefront::query()->whereIn('domain', [$host, $bare])->first();
    }

    /**
     * @return list<string>
     */
    private function platformHosts(): array
    {
        $hosts = [Str::lower((string) config('soldly.domains.platform'))];

        $extra = config('soldly.domains.platform_aliases', []);
        foreach (is_array($extra) ? $extra : [] as $alias) {
            $hosts[] = Str::lower((string) $alias);
        }

        return array_values(array_filter($hosts));
    }
}
