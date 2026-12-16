<?php

namespace App\Domain\Cells\Move;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Writes and reads the move file on the disk both cells can reach (Sprint 49.4). */
class MoveFile
{
    /**
     * @param  array<string, mixed>  $export
     */
    public static function write(array $export, int $agencyId): string
    {
        $path = 'cell-moves/agency-'.$agencyId.'-'.now()->format('Ymd-His').'.json.gz';
        $data = gzencode(json_encode($export, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 6);
        if ($data === false || ! Storage::disk((string) config('cell.move_disk'))->put($path, $data)) {
            throw new RuntimeException('The move file could not be written.');
        }

        return $path;
    }

    /**
     * @return array{manifest: array<string, mixed>, owned: array<string, list<array<string, mixed>>>, needed: array<string, list<array<string, mixed>>>}
     */
    public static function read(string $path): array
    {
        $raw = Storage::disk((string) config('cell.move_disk'))->get($path);
        $json = $raw === null ? false : gzdecode($raw);
        $data = $json === false ? null : json_decode($json, true);
        if (! is_array($data) || ! isset($data['manifest'], $data['owned'], $data['needed'])) {
            throw new RuntimeException("{$path} is not a move file.");
        }

        /** @var array{manifest: array<string, mixed>, owned: array<string, list<array<string, mixed>>>, needed: array<string, list<array<string, mixed>>>} $data */
        return $data;
    }
}
