<?php

namespace App\Domain\Agency\Move\Import;

use InvalidArgumentException;
use ZipArchive;

/**
 * Opens a ZIP an agency uploads, treating it as untrusted: no paths from inside it are ever used,
 * and the number and size of files are capped before anything is read (Sprint 34.2).
 */
final class ZipReader
{
    public const MAX_FILES = 50;

    public const MAX_FILE_BYTES = 50 * 1024 * 1024;

    public const MAX_TOTAL_BYTES = 100 * 1024 * 1024;

    /** @return list<array{name: string, bytes: string}> */
    public static function files(string $zip): array
    {
        return self::open($zip, function (ZipArchive $archive): array {
            $files = [];
            $total = 0;
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $stat = $archive->statIndex($i);
                if ($stat === false) {
                    continue;
                }
                $name = str_replace('\\', '/', (string) $stat['name']);
                $base = basename($name);
                if (str_ends_with($name, '/') || $base === '' || str_starts_with($base, '.') || str_starts_with($name, '__MACOSX/')) {
                    continue;
                }
                if (count($files) >= self::MAX_FILES) {
                    throw new InvalidArgumentException('The ZIP holds more than 50 files. Put fewer in each ZIP.');
                }
                $total += (int) $stat['size'];
                if ((int) $stat['size'] > self::MAX_FILE_BYTES || $total > self::MAX_TOTAL_BYTES) {
                    throw new InvalidArgumentException('The ZIP is too large once opened (over 100 MB, or a file over 50 MB).');
                }
                $bytes = $archive->getFromIndex($i);
                if ($bytes === false || strlen($bytes) > self::MAX_FILE_BYTES) {
                    continue;
                }
                $files[] = ['name' => mb_substr($base, 0, 120), 'bytes' => $bytes];
            }

            return $files;
        });
    }

    /**
     * Read named entries (for an Excel file, which is a ZIP inside).
     *
     * @template T
     *
     * @param  callable(ZipArchive): T  $read
     * @return T
     */
    public static function open(string $zip, callable $read): mixed
    {
        $path = tempnam(sys_get_temp_dir(), 'imp');
        if ($path === false) {
            throw new InvalidArgumentException('We could not open that file.');
        }
        try {
            file_put_contents($path, $zip);
            $archive = new ZipArchive;
            if ($archive->open($path, ZipArchive::RDONLY) !== true) {
                throw new InvalidArgumentException('We could not open that ZIP file. Try exporting it again.');
            }
            try {
                return $read($archive);
            } finally {
                $archive->close();
            }
        } finally {
            @unlink($path);
        }
    }
}
