<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Brand\BrandKits;
use App\Domain\Brand\Fonts;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;

/**
 * The listing email (Sprint 12.2): a branded HTML email for a listing moment, used by campaigns
 * (Sprint 12.5) and previewed in the template editor. Photos are linked from the storefront, not
 * attached, and every value is escaped by the Blade view.
 */
class EmailLayoutRenderer
{
    public function __construct(private readonly MarketingData $data, private readonly BrandKits $brands, private readonly PublicListings $public) {}

    public function render(Listing $listing, string $moment, ?Layout $options = null, ?string $intro = null, ?string $unsubscribeUrl = null): string
    {
        $options ??= Layout::defaults('email');
        $data = $this->data->for($listing);
        $brand = $this->brands->forListing($listing);
        [$colour, $text] = $options->colour('button', $data['brand']);
        $storefront = $this->data->storefrontFor($listing);
        $absolute = fn (string $path): string => $storefront !== null ? $storefront->url($path) : url($path);
        $photos = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->limit($options->preset === 'hero' ? 3 : 1)->get()
            ->map(fn (ListingMedia $m) => $absolute($this->public->photoUrl($listing, $m, $options->preset === 'hero' ? 'large' : 'medium')))->all();
        $l = $data['listing'];
        $agent = $l['agent'];

        return view('mail.listing', [
            'layout' => $options,
            'moment' => MarketingData::banner($moment, $l['rental']),
            'intro' => $intro,
            'unsubscribeUrl' => $unsubscribeUrl,
            'brand' => [
                'name' => $brand->name, 'colour' => $colour, 'text_on' => $text,
                'logo_url' => $brand->logoUrl() !== null ? url($brand->logoUrl()) : null,
                'font' => Fonts::LIST[$brand->bodyFont]['css'], 'heading_font' => Fonts::LIST[$brand->headingFont]['css'],
                'legal' => $brand->legalLines(), 'disclaimer' => $brand->disclaimer,
            ],
            'listing' => [
                'headline' => $l['headline'], 'price' => $l['price'], 'address' => $l['address'], 'facts' => implode(' · ', $l['facts']),
                'description' => mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $l['description'])), 0, 420, '…'),
                'url' => $l['url'], 'photos' => $photos,
            ],
            'agent' => $agent !== null ? ['name' => $agent['name'], 'title' => $agent['title'], 'phone' => $agent['phone'], 'email' => $agent['email']] : null,
        ])->render();
    }
}
