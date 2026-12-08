<?php

namespace App\Domain\Listing\Media;

/**
 * Where listing files live. Private: files are only reachable through short-lived signed links.
 * Production uses DigitalOcean Spaces in Sydney; development and tests use the local disk.
 */
interface MediaStore
{
    public function name(): string;

    public function put(string $path, string $contents, string $mime): void;

    public function get(string $path): ?string;

    public function delete(string $path): void;

    /** A link to the file that works for $minutes. */
    public function url(string $path, int $minutes = 60): string;
}
