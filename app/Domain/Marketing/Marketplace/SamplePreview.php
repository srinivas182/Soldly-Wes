<?php

namespace App\Domain\Marketing\Marketplace;

use App\Domain\Marketing\Templates\BrochureRenderer;
use App\Domain\Marketing\Templates\Layout;
use App\Domain\Marketing\Templates\PrintCardRenderer;
use App\Domain\Marketing\Templates\SignRenderer;
use App\Domain\Marketing\Templates\SocialImageRenderer;
use App\Domain\Marketing\Templates\WindowCardRenderer;
use Illuminate\Http\Response;
use InvalidArgumentException;

/**
 * A template drawn on a sample brand and listing (Sprint 12.3), for designers building templates
 * and for SoldSolo's review, where no real agency or listing should be used.
 */
class SamplePreview
{
    public function __construct(
        private readonly BrochureRenderer $brochures,
        private readonly SignRenderer $signs,
        private readonly SocialImageRenderer $social,
        private readonly WindowCardRenderer $windows,
        private readonly PrintCardRenderer $cards,
    ) {}

    /**
     * @return list<string>
     */
    public static function sizes(string $kind): array
    {
        return match ($kind) {
            'sign' => array_keys(SignRenderer::SIZES),
            'window_card' => array_keys(WindowCardRenderer::SIZES),
            'social' => array_keys(SocialImageRenderer::SIZES),
            default => [],
        };
    }

    public function render(string $kind, Layout $layout, string $brand, string $listing, string $moment, ?string $size): Response
    {
        $data = SampleListings::data($brand, $listing);
        $sizes = self::sizes($kind);
        $size = in_array($size, $sizes, true) ? (string) $size : ($sizes[0] ?? '');
        $headers = ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'];
        $pdf = fn (string $bytes): Response => response($bytes, 200, ['Content-Type' => 'application/pdf', ...$headers]);

        return match ($kind) {
            'brochure' => $pdf($this->brochures->render($data, $layout->preset, $layout)),
            'sign' => $pdf($this->signs->render($data, $size, $moment, $layout)),
            'window_card' => $pdf($this->windows->render($data, $size, $moment, $layout)),
            'postcard', 'dl_flyer' => $pdf($this->cards->render($data, $kind, $moment === 'sold' ? 'sold' : 'just_listed', $layout)),
            'social' => response($this->social->render($data, $size, $moment, $layout), 200, ['Content-Type' => 'image/jpeg', ...$headers]),
            default => throw new InvalidArgumentException("No sample preview for {$kind}."),
        };
    }
}
