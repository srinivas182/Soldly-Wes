<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Agency\Models\Agency;
use App\Domain\Brand\BrandKits;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes and keeps a listing's marketing pieces: three brochures, signboard artwork in two
 * sizes and social images in four sizes for the moments that fit the listing now. Pieces are
 * remade only when something they show has changed (the version hash).
 */
class MarketingAssets
{
    /** Bump when a layout changes, so every listing's pieces are remade. */
    private const RENDER_VERSION = 1;

    public function __construct(
        private readonly MarketingData $data,
        private readonly BrochureRenderer $brochures,
        private readonly SignRenderer $signs,
        private readonly SocialImageRenderer $social,
        private readonly MediaStore $store,
        private readonly BrandKits $brands,
        private readonly Templates $templates,
        private readonly WindowCardRenderer $windowCards,
        private readonly PrintCardRenderer $printCards,
    ) {}

    /** A hash of everything the pieces show. */
    public function version(Listing $listing): string
    {
        // Always from the database, so in-memory values (an int that will be stored as a
        // decimal, say) never make a change that is not there.
        $listing = Listing::acrossAgencies()->find($listing->id) ?? $listing;
        $storefront = $this->data->storefrontFor($listing);
        $agency = $listing->agency_id !== null ? Agency::query()->find($listing->agency_id) : null;
        $media = $listing->media()->whereIn('type', [MediaType::Photo->value, MediaType::FloorPlan->value])->orderBy('id')->get(['id', 'position', 'updated_at', 'is_digitally_altered'])
            // Altered photos add a marker so their pieces are remade with the label (Sprint 46.3); others hash as before.
            ->map(fn ($m) => $m->id.':'.$m->position.':'.$m->updated_at?->timestamp.($m->is_digitally_altered ? ':a' : ''))->implode(',');

        return md5((string) json_encode([
            self::RENDER_VERSION,
            $listing->only(['headline', 'description', 'price_mode', 'price_min', 'price_max', 'price_display', 'rent_per_week', 'status', 'sale_method', 'bedrooms', 'bathrooms', 'car_spaces', 'land_area', 'features', 'highlights', 'display_street_address', 'street_number', 'street_name', 'suburb_name', 'sold_price', 'sold_price_disclosed', 'just_sold_consent']),
            $media,
            $storefront?->only(['name', 'primary_color', 'logo_path', 'slug', 'domain', 'brochure_layout']),
            $agency?->only(['name', 'legal_name', 'licence_number', 'phone', 'email']),
            // The resolved brand kit (agency and office): any change remakes the pieces.
            array_diff_key(get_object_vars($this->brands->forListing($listing)), ['version' => 1]),
            // The templates (Sprint 12.2): a changed template or choice remakes the pieces.
            $this->templates->version($listing),
            $listing->lead_agent_id,
        ]));
    }

    /** Make (or remake) the pieces. Returns false when there is nothing to make them from yet. */
    public function generate(Listing $listing): bool
    {
        if (! $listing->media()->where('type', MediaType::Photo->value)->exists()) {
            return false;
        }
        $version = $this->version($listing);
        $current = DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->pluck('version')->unique()->all();
        if ($current === [$version]) {
            return true;
        }

        $data = $this->data->for($listing);
        $moments = MarketingData::moments($listing);
        $pieces = [];
        foreach (array_keys(BrochureRenderer::LAYOUTS) as $layout) {
            $pieces[] = ['brochure', $layout, 'application/pdf', fn () => $this->brochures->render($data, $layout)];
        }
        // The agency's own brochure template, when it isn't one of the three built-ins.
        $brochure = $this->templates->resolve($listing, 'brochure');
        if (! $brochure->isBuiltIn() || ! $brochure->options()->isDefault()) {
            $pieces[] = ['brochure', 'template', 'application/pdf', fn () => $this->brochures->render($data, 'classic', $brochure->options())];
        }
        $sign = $this->templates->resolve($listing, 'sign')->options();
        foreach (array_keys(SignRenderer::SIZES) as $size) {
            $pieces[] = ['sign', $size, 'application/pdf', fn () => $this->signs->render($data, $size, $moments[0], $sign)];
        }
        $window = $this->templates->resolve($listing, 'window_card')->options();
        foreach (array_keys(WindowCardRenderer::SIZES) as $size) {
            $pieces[] = ['window_card', $size, 'application/pdf', fn () => $this->windowCards->render($data, $size, $moments[0], $window)];
        }
        foreach ($moments as $moment) {
            $social = $this->templates->resolve($listing, 'social', $moment)->options();
            foreach (array_keys(SocialImageRenderer::SIZES) as $size) {
                $pieces[] = ['social', "{$size}-{$moment}", 'image/jpeg', fn () => $this->social->render($data, $size, $moment, $social)];
            }
            // Letterbox pieces for just listed and just sold.
            if (in_array($moment, ['just_listed', 'sold'], true) && ! $data['listing']['rental']) {
                foreach (['postcard', 'dl_flyer'] as $kind) {
                    $card = $this->templates->resolve($listing, $kind, $moment)->options();
                    $pieces[] = [$kind, $moment, 'application/pdf', fn () => $this->printCards->render($data, $kind, $moment, $card)];
                }
            }
        }

        $keep = [];
        foreach ($pieces as [$kind, $variant, $mime, $render]) {
            $bytes = $render();
            $path = "listings/{$listing->public_id}/marketing/{$kind}-{$variant}-".Str::lower(Str::random(8)).($mime === 'image/jpeg' ? '.jpg' : '.pdf');
            $this->store->put($path, $bytes, $mime);
            $old = DB::table('listing_marketing_assets')->where(['listing_id' => $listing->id, 'kind' => $kind, 'variant' => $variant])->value('path');
            DB::table('listing_marketing_assets')->updateOrInsert(
                ['listing_id' => $listing->id, 'kind' => $kind, 'variant' => $variant],
                ['path' => $path, 'mime_type' => $mime, 'size_bytes' => strlen($bytes), 'version' => $version, 'generated_at' => now(), 'updated_at' => now(), 'created_at' => now()],
            );
            if (is_string($old)) {
                $this->store->delete($old);
            }
            $keep[] = "{$kind}:{$variant}";
        }

        // Pieces for moments that no longer fit (a sold listing has no "just listed" images).
        foreach (DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->get() as $row) {
            if (! in_array("{$row->kind}:{$row->variant}", $keep, true)) {
                $this->store->delete((string) $row->path);
                DB::table('listing_marketing_assets')->where('id', $row->id)->delete();
            }
        }

        return true;
    }

    /**
     * The pieces for the studio, with short-lived download links, the storefront's chosen
     * brochure first.
     *
     * @return list<array{kind: string, variant: string, label: string, url: string, size: int, generated_at: string}>
     */
    public function present(Listing $listing): array
    {
        $brochure = $this->templates->resolve($listing, 'brochure');
        $default = ! $brochure->isBuiltIn() || ! $brochure->options()->isDefault() ? 'template' : $brochure->options()->preset;
        $rows = DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->get();
        $order = ['brochure' => 0, 'window_card' => 1, 'sign' => 2, 'postcard' => 3, 'dl_flyer' => 4, 'social' => 5];
        $sorted = $rows->sortBy(fn ($row) => sprintf('%d%d%s', $order[$row->kind] ?? 3, $row->variant === $default ? 0 : 1, $row->variant))->values();
        $items = [];
        foreach ($sorted as $row) {
            $items[] = [
                'kind' => (string) $row->kind,
                'variant' => (string) $row->variant,
                'label' => $this->label((string) $row->kind, (string) $row->variant),
                'url' => $this->store->url((string) $row->path, 60),
                'size' => (int) $row->size_bytes,
                'generated_at' => (string) $row->generated_at,
            ];
        }

        return $items;
    }

    /** The link-preview image for the listing's current moment, if made. */
    public function sharePath(Listing $listing): ?string
    {
        $path = DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->where('kind', 'social')
            ->where('variant', 'link-'.MarketingData::moments($listing)[0])->value('path');

        return is_string($path) ? $path : null;
    }

    private function label(string $kind, string $variant): string
    {
        if ($kind === 'brochure') {
            return $variant === 'template' ? 'Brochure, your agency\'s template (A4 PDF)' : 'Brochure, '.(BrochureRenderer::LAYOUTS[$variant] ?? $variant).' (A4 PDF)';
        }
        if ($kind === 'window_card') {
            return 'Window card, '.strtoupper($variant).' landscape (PDF with 3 mm bleed)';
        }
        if ($kind === 'postcard' || $kind === 'dl_flyer') {
            return ($kind === 'postcard' ? 'Letterbox postcard, A6' : 'DL flyer').', '.strtolower(MarketingData::banner($variant, false)).' (two-sided PDF with 3 mm bleed)';
        }
        if ($kind === 'sign') {
            return 'Signboard artwork, '.str_replace('x', ' × ', $variant).' mm (PDF with 3 mm bleed)';
        }
        [$size, $moment] = explode('-', $variant, 2) + [1 => ''];
        $sizes = ['square' => 'square post', 'portrait' => 'portrait post', 'story' => 'story', 'link' => 'link preview'];

        return MarketingData::banner($moment, false).': '.($sizes[$size] ?? $size).' ('.implode(' × ', SocialImageRenderer::SIZES[$size] ?? []).')';
    }
}
