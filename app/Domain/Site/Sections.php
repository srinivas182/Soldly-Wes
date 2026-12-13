<?php

namespace App\Domain\Site;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cleans what the editor sends (Sprint 19.4): only known section types and fields are kept,
 * text is trimmed and cut to its limit, and links and images must be safe. Nothing the editor
 * sends is ever rendered as HTML.
 */
final class Sections
{
    public const MAX_SECTIONS = 40;

    /**
     * @param  array<mixed>  $sections
     * @return list<array{id: string, type: string, hidden: bool, hide_mobile: bool, data: array<string, mixed>}>
     */
    public static function clean(array $sections, string $site): array
    {
        $allowed = SectionTypes::forSite($site);
        $out = [];
        foreach (array_slice(array_values($sections), 0, self::MAX_SECTIONS) as $i => $section) {
            if (! is_array($section) || ! is_string($section['type'] ?? null) || ! isset($allowed[$section['type']])) {
                throw ValidationException::withMessages(["sections.$i" => 'That kind of section is not available here.']);
            }
            $type = $allowed[$section['type']];
            $id = is_string($section['id'] ?? null) && preg_match('/^[a-z0-9-]{4,40}$/', $section['id']) === 1 ? $section['id'] : Str::lower(Str::random(10));
            $data = is_array($section['data'] ?? null) ? $section['data'] : [];
            $out[] = [
                'id' => $id,
                'type' => $section['type'],
                'hidden' => (bool) ($section['hidden'] ?? false),
                'hide_mobile' => (bool) ($section['hide_mobile'] ?? false), // Sprint 30.5
                'data' => self::fields($type['fields'], $data, "sections.$i.data"),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    private static function fields(array $fields, array $data, string $path): array
    {
        $out = [];
        foreach ($fields as $name => $field) {
            $value = $data[$name] ?? null;
            $clean = match ($field['type']) {
                'text', 'textarea' => is_scalar($value) ? Str::limit(trim((string) $value), (int) ($field['max'] ?? 500), '') : '',
                'url' => self::url($value),
                'image' => self::image($value),
                'select' => is_scalar($value) && array_key_exists((string) $value, $field['options']) ? (string) $value : (string) array_key_first($field['options']),
                'bool' => (bool) $value,
                'items' => self::items($field, $value, "$path.$name"),
                default => null,
            };
            if (($field['required'] ?? false) && ($clean === '' || $clean === null)) {
                throw ValidationException::withMessages(["$path.$name" => ($field['label'] ?? $name).' is needed.']);
            }
            $out[$name] = $clean;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<array<string, mixed>>
     */
    private static function items(array $field, mixed $value, string $path): array
    {
        if (! is_array($value)) {
            return [];
        }
        $items = [];
        foreach (array_slice(array_values($value), 0, (int) ($field['max_items'] ?? 12)) as $i => $item) {
            if (is_array($item)) {
                $items[] = self::fields($field['fields'], $item, "$path.$i");
            }
        }

        return $items;
    }

    /** Links: a page on this site, an anchor, https, mailto or tel. Anything else is dropped. */
    public static function url(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('#^(/(?!/)|\#|https://|mailto:|tel:)#i', $value) === 1 && preg_match('/[\s<>"\'`]/', $value) === 0) {
            return Str::limit($value, 500, '');
        }

        return '';
    }

    /** Images: uploaded to SoldSolo (a /storage path), the templates' own photos (Sprint 30.7), or an https address. */
    public static function image(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            return '';
        }

        return preg_match('#^(/storage/site/[A-Za-z0-9/_.-]+|/images/site-templates/(?:library/)?[a-z0-9-]+\.jpg|https://[^\s<>"\'`]+)$#', $value) === 1 ? Str::limit($value, 500, '') : '';
    }
}
