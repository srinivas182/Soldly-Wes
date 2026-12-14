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
        return (string) config('soldly.brand.name', 'Soldly');
    }

    public static function domain(): string
    {
        return (string) config('soldly.brand.domain', 'soldsolo.com.au');
    }

    /**
     * Fixed text (constants, prompts, lists) in today's brand: "{brand}" and "{domain}" are the
     * placeholders to write (Sprint 37.1); the old literal name is still replaced for older text.
     */
    public static function text(string $text): string
    {
        return str_replace(['{domain}', '{brand}', 'soldsolo.com.au', 'SoldSolo'], [self::domain(), self::name(), self::domain(), self::name()], $text);
    }

    /**
     * The same for every string in a nested array (feature lists, settings defaults).
     *
     * @template T of array
     *
     * @param  T  $value
     * @return T
     */
    public static function deep(array $value): array
    {
        array_walk_recursive($value, function (&$v): void {
            if (is_string($v)) {
                $v = self::text($v);
            }
        });

        return $value;
    }
}
