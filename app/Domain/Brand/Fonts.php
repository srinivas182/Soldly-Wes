<?php

namespace App\Domain\Brand;

use App\Domain\Marketing\Templates\TrueTypeFont;

/**
 * The brand fonts agencies choose from: open-licence fonts bundled with SoldSolo (licences in
 * resources/fonts/brand/LICENSES.txt), embedded in PDFs and drawn into images. Inter is the
 * default: images use the bundled Inter files and PDFs keep the standard Helvetica, so pieces
 * made before brand kits look the same.
 */
class Fonts
{
    public const DEFAULT = 'inter';

    /** @var array<string, array{label: string, kind: string, css: string}> */
    public const LIST = [
        'inter' => ['label' => 'Inter', 'kind' => 'Sans serif', 'css' => 'Inter, ui-sans-serif, system-ui, sans-serif'],
        'poppins' => ['label' => 'Poppins', 'kind' => 'Sans serif, geometric', 'css' => '"Brand Poppins", ui-sans-serif, sans-serif'],
        'fira-sans' => ['label' => 'Fira Sans', 'kind' => 'Sans serif', 'css' => '"Brand Fira Sans", ui-sans-serif, sans-serif'],
        'carlito' => ['label' => 'Carlito', 'kind' => 'Sans serif, like Calibri', 'css' => '"Brand Carlito", Calibri, ui-sans-serif, sans-serif'],
        'liberation-sans' => ['label' => 'Liberation Sans', 'kind' => 'Sans serif, like Arial', 'css' => '"Brand Liberation Sans", Arial, ui-sans-serif, sans-serif'],
        'liberation-serif' => ['label' => 'Liberation Serif', 'kind' => 'Serif, like Times', 'css' => '"Brand Liberation Serif", "Times New Roman", ui-serif, serif'],
        'crimson-text' => ['label' => 'Crimson Text', 'kind' => 'Serif, book style', 'css' => '"Brand Crimson Text", ui-serif, serif'],
        'cardo' => ['label' => 'Cardo', 'kind' => 'Serif, classic', 'css' => '"Brand Cardo", ui-serif, serif'],
    ];

    public static function valid(?string $key): string
    {
        return $key !== null && isset(self::LIST[$key]) ? $key : self::DEFAULT;
    }

    /** Font file for drawing images (GD). */
    public static function imageFile(?string $key, bool $bold): string
    {
        $key = self::valid($key);

        return $key === self::DEFAULT
            ? resource_path('fonts/Inter-'.($bold ? 'Bold' : 'Regular').'.otf')
            : resource_path("fonts/brand/{$key}-".($bold ? 'Bold' : 'Regular').'.ttf');
    }

    /** Font to embed in a PDF, or null for the standard Helvetica. */
    public static function pdf(?string $key, bool $bold): ?TrueTypeFont
    {
        $key = self::valid($key);

        return $key === self::DEFAULT ? null : TrueTypeFont::load(self::imageFile($key, $bold));
    }

    /** Web font file name for a key and weight, served from /brand-fonts. */
    public static function webFile(?string $key, bool $bold): ?string
    {
        $key = self::valid($key);

        return $key === self::DEFAULT ? null : "{$key}-".($bold ? 'Bold' : 'Regular').'.ttf';
    }

    /**
     * For the browser: each font's label, description, CSS stack and files.
     *
     * @return list<array{key: string, label: string, kind: string, css: string, regular: string|null, bold: string|null}>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::LIST as $key => $font) {
            $regular = self::webFile($key, false);
            $bold = self::webFile($key, true);
            $out[] = ['key' => $key, 'label' => $font['label'], 'kind' => $font['kind'], 'css' => $font['css'],
                'regular' => $regular !== null ? '/brand-fonts/'.$regular : null, 'bold' => $bold !== null ? '/brand-fonts/'.$bold : null];
        }

        return $out;
    }
}
