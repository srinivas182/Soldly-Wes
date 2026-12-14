<?php

namespace App\Domain\Marketing\Seo;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Network\AgentSites;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Support\Brand;
use Illuminate\Http\Request;

/**
 * The indexable pages of the current site. Only pages that pass their index rules are listed
 * (published guides, suburb pages with real content).
 */
class Sitemap
{
    public function __construct(
        private readonly Request $request,
        private readonly CurrentStorefront $storefront,
        private readonly SuburbPages $suburbPages,
        private readonly PublicListings $listings,
        private readonly AgentDirectory $directory,
    ) {}

    /**
     * @return list<array{loc: string, lastmod: string, title: string}>
     */
    public function entries(): array
    {
        $base = $this->request->getSchemeAndHttpHost();
        $updated = (string) config('soldly.legal.updated');
        $today = now()->toDateString();
        $time = strtotime($updated);
        $legal = $time !== false ? date('Y-m-d', $time) : $today;
        $entries = [];
        $add = function (string $path, string $title, string $lastmod) use ($base, &$entries): void {
            $entries[] = ['loc' => $base.$path, 'lastmod' => $lastmod, 'title' => $title];
        };

        $storefront = $this->storefront->get();

        if ($storefront === null) {
            // The main site (Sprint 29): search, ways to sell, agents and agencies.
            $add('/', Brand::name().': private-sale and agency software for Australia', $today); // Sprint 36.1
            foreach ([
                '/buy' => 'Homes for sale', '/rent' => 'Homes for rent', '/sold' => 'Recently sold',
                '/agents' => 'Find a real estate agent', '/sell' => 'Three ways to sell your home',
                '/sell/privately' => 'Sell your home yourself', '/sell/agent-assisted' => 'Sell with an agent\'s help',
                '/sell/with-an-agent' => 'Sell with a local agent', '/websites' => 'Websites for agents and agencies',
                '/pricing' => 'Prices', '/join' => 'Join', '/go-independent' => 'Going independent? See what you would keep', '/features' => 'Features', '/pricing/sell-it-yourself' => 'Sell it yourself', '/for-agencies' => 'For agencies', '/for-agents' => 'For agents', '/move' => ('Move to '.Brand::name().' free'),
            ] as $path => $title) {
                $add($path, $title, $today);
            }
            foreach ($this->directory->profilesForSitemap() as $profile) {
                $add($this->directory->path($profile), (string) $profile->user?->name, $profile->updated_at?->toDateString() ?? $today);
            }
            foreach ($this->directory->storefronts() as $front) {
                $add('/agencies/'.$front->slug, (string) ($front->agency->name ?? $front->name), $front->updated_at?->toDateString() ?? $today);
            }
            $add('/help', 'Help centre', $today);
            $add('/about', 'About '.Brand::name(), $today);
            $add('/contact', 'Contact', $today);
        } else {
            $add('/', 'Sell your home privately', $today);
            $add('/estimate', 'Free price estimate', $today);
            $add('/buyer-alerts', 'Home alerts for buyers', $today);
            $add('/properties', 'Properties for sale', $today);
            $add('/contact-us', 'Contact us', $today);
            if ($storefront->about !== null && $storefront->about !== '') {
                $add('/about-us', 'About us', $today);
            }
            if ($storefront->toPublicArray()['has_team']) {
                $add('/our-team', 'Our team', $today);
            }
            if ($storefront->agency_id !== null) { // network agents' pages (Sprint 18.2)
                $sites = app(AgentSites::class);
                foreach (AgentSite::query()->with('user')->where('agency_id', $storefront->agency_id)->where('published', true)->get() as $site) {
                    if ($sites->current($site)) {
                        $add($site->path(), $site->user->name, $site->updated_at?->toDateString() ?? $today);
                    }
                }
            }
            foreach ($this->listings->owned($storefront)->published()->latest('listed_at')->take(5000)->get() as $listing) {
                $add($this->listings->path($listing), (string) ($listing->headline ?? $listing->displayAddress()), $listing->updated_at?->toDateString() ?? $today);
            }

            if ($storefront->is_house) {
                $this->houseEntries($storefront, $add);
            }
        }

        foreach (['/privacy' => 'Privacy policy', '/terms' => 'Terms of use', '/collection-notice' => 'Collection notice'] as $path => $title) {
            $add($path, $title, $legal);
        }

        return $entries;
    }

    /**
     * @param  callable(string, string, string): void  $add
     */
    private function houseEntries(Storefront $storefront, callable $add): void
    {
        $published = (array) config('content.guides_published');
        $reviewed = date('Y-m-d', (int) strtotime((string) config('content.guides_reviewed')));
        /** @var array<string, array{name: string}> $guides */
        $guides = (array) config('content.guides');

        if ($published !== []) {
            $add('/guides', 'Selling privately: state guides', $reviewed);
        }
        foreach ($guides as $state => $guide) {
            if (in_array($state, $published, true)) {
                $add('/guides/selling-privately-in-'.strtolower($state), "Selling privately in {$guide['name']}", $reviewed);
            }
        }

        foreach ($this->suburbPages->indexable()->take(5000) as $suburb) {
            /** @var Suburb $suburb */
            $add($this->suburbPages->path($suburb), "Sell privately in {$suburb->name} {$suburb->state}", now()->toDateString());
        }
    }
}
