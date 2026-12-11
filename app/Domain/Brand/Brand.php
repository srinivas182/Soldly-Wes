<?php

namespace App\Domain\Brand;

use App\Domain\Storefront\Branding\Colours;
use Illuminate\Support\Facades\Storage;

/**
 * A resolved brand: the agency's kit with any office changes applied, or SoldSolo's own house
 * brand for private sellers. Everything that carries a brand (pieces, proposals, vendor reports,
 * emails, storefronts) reads it from here.
 */
final class Brand
{
    public function __construct(
        public readonly string $name,
        public readonly string $primary,
        public readonly ?string $secondary = null,
        public readonly ?string $accent = null,
        public readonly ?string $logoPath = null,
        public readonly ?string $logoReversedPath = null,
        public readonly ?string $iconPath = null,
        public readonly string $headingFont = Fonts::DEFAULT,
        public readonly string $bodyFont = Fonts::DEFAULT,
        public readonly ?string $licensee = null,
        public readonly ?string $licence = null,
        public readonly ?string $abn = null,
        public readonly ?string $disclaimer = null,
        public readonly ?string $tone = null,
        public readonly ?string $avoid = null,
        public readonly ?string $tagline = null,
        public readonly ?string $heroPath = null,
        public readonly ?string $version = null,
    ) {}

    /** The primary colour, darkened where needed so text and buttons in it stay readable. */
    public function colour(): string
    {
        return Colours::accessible($this->primary);
    }

    /** Text colour on the primary colour. */
    public function textOn(): string
    {
        return Colours::textOn($this->colour());
    }

    public function logoUrl(): ?string
    {
        return $this->logoPath !== null ? Storage::disk('public')->url($this->logoPath) : null;
    }

    public function logoReversedUrl(): ?string
    {
        return $this->logoReversedPath !== null ? Storage::disk('public')->url($this->logoReversedPath) : null;
    }

    /** Logo bytes for drawing on a coloured background: the reversed logo when there is one. */
    public function logoBytesOnColour(): ?string
    {
        $path = $this->logoReversedPath ?? $this->logoPath;

        return $path !== null ? Storage::disk('public')->get($path) : null;
    }

    /**
     * Lines printed at the foot of every piece: the licensee, licence and ABN, then the disclaimer.
     *
     * @return list<string>
     */
    public function legalLines(): array
    {
        return array_values(array_filter([
            $this->licensee,
            implode('  ·  ', array_filter([$this->licence, $this->abn !== null ? 'ABN '.$this->abn : null])) ?: null,
        ]));
    }

    /** Words for AI drafting, so captions and notes sound like the agency. */
    public function voice(): string
    {
        $parts = [];
        if ($this->tone !== null && $this->tone !== '') {
            $parts[] = "Write in this tone: {$this->tone}.";
        }
        if ($this->avoid !== null && $this->avoid !== '') {
            $parts[] = "Never use these words: {$this->avoid}.";
        }

        return implode(' ', $parts);
    }

    /**
     * For the browser.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'primary' => $this->primary,
            'secondary' => $this->secondary,
            'accent' => $this->accent,
            'colour' => $this->colour(),
            'text_on' => $this->textOn(),
            'logo_url' => $this->logoUrl(),
            'logo_reversed_url' => $this->logoReversedUrl(),
            'icon_url' => $this->iconPath !== null ? Storage::disk('public')->url($this->iconPath) : null,
            'heading_font' => $this->headingFont,
            'body_font' => $this->bodyFont,
            'heading_css' => Fonts::LIST[$this->headingFont]['css'],
            'body_css' => Fonts::LIST[$this->bodyFont]['css'],
            'legal' => $this->legalLines(),
            'disclaimer' => $this->disclaimer,
            'tagline' => $this->tagline,
        ];
    }
}
