<?php

namespace App\Domain\Marketing\Seo;

use App\Domain\Storefront\CurrentStorefront;
use App\Support\Brand;

/**
 * Who the current site is, from one source, so names and details are identical in pages and
 * structured data (entity consistency): SoldSolo for agencies, SoldSolo's own storefront, or an
 * agency's storefront.
 */
class SiteIdentity
{
    public function __construct(private readonly CurrentStorefront $storefront) {}

    public function name(): string
    {
        return $this->storefront->get()->name ?? (string) config('soldly.brand.name', Brand::name());
    }

    public function description(): string
    {
        $storefront = $this->storefront->get();

        if ($storefront === null) {
            return 'Homes for sale and rent from local agencies and private sellers, every way to sell side by side, and local agents with free appraisals. Hosted in Australia.'; // the main site (Sprint 29.10)
        }

        return $storefront->is_house
            ? 'Sell your home privately in Australia, with no commission and help from local agents when you want it.'
            : 'Private sale service by '.($storefront->agency->name ?? $storefront->name).'.';
    }

    /**
     * Organization (or RealEstateAgent for agency storefronts) and WebSite nodes.
     *
     * @return list<array<string, mixed>>
     */
    public function schema(string $home): array
    {
        $storefront = $this->storefront->get();
        $agency = $storefront?->agency;

        $org = array_filter([
            '@type' => $agency !== null ? 'RealEstateAgent' : 'Organization',
            '@id' => $home.'#organization',
            'name' => $agency->name ?? $this->name(),
            'url' => $home,
            'description' => $this->description(),
            'email' => $agency?->email,
            'telephone' => $agency?->phone,
            'areaServed' => 'AU',
            'identifier' => $agency === null ? $this->abn() : null,
            'sameAs' => $agency === null ? $this->sameAs() : null,
        ], fn ($v) => $v !== null && $v !== []);

        return [
            $org,
            [
                '@type' => 'WebSite',
                '@id' => $home.'#website',
                'name' => $this->name(),
                'url' => $home,
                'inLanguage' => 'en-AU',
                'publisher' => ['@id' => $home.'#organization'],
            ],
        ];
    }

    private function abn(): ?string
    {
        $abn = config('soldly.legal.abn');

        return is_string($abn) && $abn !== '' ? 'ABN '.$abn : null;
    }

    /**
     * @return list<string>
     */
    private function sameAs(): array
    {
        $links = config('soldly.same_as', []);

        return is_array($links) ? array_values(array_filter($links, 'is_string')) : [];
    }
}
