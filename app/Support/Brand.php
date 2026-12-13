<?php

namespace App\Support;

/**
 * The name and domain people read (Sprint 32.3). Code, config keys and commands keep "soldly";
 * everything shown in pages, emails, PDFs and invoices comes from here, so the move from SoldSolo
 * to Soldly is a setting, not a code change.
 */
final class Brand
{
    public static function name(): string
    {
        return (string) config('soldly.brand.name', 'SoldSolo');
    }

    public static function domain(): string
    {
        return (string) config('soldly.brand.domain', 'soldsolo.com.au');
    }

    /** Fixed text written with the old name (constants, prompts) in today's brand. */
    public static function text(string $text): string
    {
        return str_replace(['soldsolo.com.au', 'SoldSolo'], [self::domain(), self::name()], $text);
    }
}
