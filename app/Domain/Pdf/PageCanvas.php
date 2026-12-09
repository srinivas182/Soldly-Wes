<?php

namespace App\Domain\Pdf;

use App\Domain\Marketing\Templates\PdfDocument;

/**
 * Draws a simple A4 page (text and JPEG images) as PDF content, for pages added to an existing PDF:
 * signature pages and signing certificates. Coordinates are from the top-left, in points.
 */
final class PageCanvas
{
    public const W = 595.28;

    public const H = 841.89;

    public const M = 48;

    private string $ops = '';

    private float $y = self::M;

    /** @var array<string, string> image name => JPEG bytes */
    private array $images = [];

    private PdfDocument $measure;

    public function __construct()
    {
        $this->measure = new PdfDocument;
    }

    public function y(): float
    {
        return $this->y;
    }

    public function full(float $needed = 40): bool
    {
        return $this->y + $needed > self::H - self::M;
    }

    public function line(string $text, float $size = 10, string $font = 'F1', float $indent = 0): self
    {
        foreach ($this->measure->wrap($text, self::W - 2 * self::M - $indent, $size, $font === 'F2') as $wrapped) {
            $this->ops .= sprintf("BT /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $font, $size, self::M + $indent, self::H - $this->y - $size, self::escape($wrapped));
            $this->y += $size * 1.45;
        }

        return $this;
    }

    public function gap(float $points = 8): self
    {
        $this->y += $points;

        return $this;
    }

    public function rule(): self
    {
        $this->ops .= sprintf("0.8 G 0.5 w %.2F %.2F m %.2F %.2F l S 0 G\n", self::M, self::H - $this->y, self::W - self::M, self::H - $this->y);
        $this->y += 6;

        return $this;
    }

    /** A JPEG at the current line, $height points tall. */
    public function image(string $jpeg, float $height, float $maxWidth = 220): self
    {
        $size = @getimagesizefromstring($jpeg);
        if ($size === false || $size[0] === 0) {
            return $this;
        }
        $width = min($maxWidth, $height * $size[0] / $size[1]);
        $height = $width * $size[1] / $size[0];
        $name = 'Im'.(count($this->images) + 1);
        $this->images[$name] = $jpeg;
        $this->ops .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q\n", $width, $height, self::M, self::H - $this->y - $height, $name);
        $this->y += $height + 4;

        return $this;
    }

    /** Write this page into an incremental update. */
    public function addTo(PdfUpdate $update): PdfRef
    {
        $fonts = new PdfDict;
        foreach (['F1' => 'Helvetica', 'F2' => 'Helvetica-Bold', 'F3' => 'Helvetica-Oblique'] as $key => $base) {
            $fonts->set($key, new PdfDict(['Type' => new PdfName('Font'), 'Subtype' => new PdfName('Type1'), 'BaseFont' => new PdfName($base), 'Encoding' => new PdfName('WinAnsiEncoding')]));
        }
        $resources = new PdfDict(['Font' => $fonts]);
        if ($this->images !== []) {
            $objects = new PdfDict;
            foreach ($this->images as $name => $jpeg) {
                $size = getimagesizefromstring($jpeg);
                $objects->set($name, $update->add(new PdfDict([
                    'Type' => new PdfName('XObject'), 'Subtype' => new PdfName('Image'),
                    'Width' => $size === false ? 1 : $size[0], 'Height' => $size === false ? 1 : $size[1],
                    'ColorSpace' => new PdfName('DeviceRGB'), 'BitsPerComponent' => 8, 'Filter' => new PdfName('DCTDecode'),
                ]), $jpeg));
            }
            $resources->set('XObject', $objects);
        }

        return $update->appendPage($resources, $this->ops, [self::W, self::H]);
    }

    private static function escape(string $text): string
    {
        return strtr(PdfStamper::winAnsi($text), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }
}
