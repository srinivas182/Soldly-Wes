<?php

namespace App\Domain\Pdf;

/**
 * A dictionary. Keys are names without the slash; values are parsed PDF values (PdfDict, list,
 * PdfName, PdfRef, PdfString, int, float, bool, null).
 */
final class PdfDict
{
    /**
     * @param  array<string, mixed>  $items
     */
    public function __construct(public array $items = []) {}

    public function get(string $key): mixed
    {
        return $this->items[$key] ?? null;
    }

    public function set(string $key, mixed $value): self
    {
        $this->items[$key] = $value;

        return $this;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->items);
    }

    public function name(string $key): ?string
    {
        $value = $this->get($key);

        return $value instanceof PdfName ? $value->name : null;
    }
}
