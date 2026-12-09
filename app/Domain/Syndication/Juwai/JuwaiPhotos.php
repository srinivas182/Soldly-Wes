<?php

namespace App\Domain\Syndication\Juwai;

use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;

/**
 * Juwai takes JPG photos of at least 800 × 600 at 4:3 (Sprint 13.5). A 4:3 copy is cropped
 * from the middle of each photo and kept as the "juwai" variant; the original isn't touched.
 * Photos too small for Juwai are skipped and counted.
 */
class JuwaiPhotos
{
    public const MIN_W = 800;

    public const MIN_H = 600;

    public function __construct(private readonly MediaStore $store) {}

    /** @return array{made: int, too_small: int} */
    public function ensure(Listing $listing): array
    {
        $made = 0;
        $small = 0;
        foreach ($listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->limit(36)->get() as $media) {
            /** @var ListingMedia $media */
            if (isset($media->variant_paths['juwai'])) {
                $made++;

                continue;
            }
            $source = $media->variant_paths['large'] ?? $media->path;
            $bytes = is_string($source) ? $this->store->get($source) : null;
            $jpeg = $bytes !== null ? self::crop($bytes) : null;
            if ($jpeg === null) {
                $small++;

                continue;
            }
            $path = "listings/{$listing->public_id}/juwai-{$media->id}.jpg";
            $this->store->put($path, $jpeg, 'image/jpeg');
            $media->forceFill(['variant_paths' => [...($media->variant_paths ?? []), 'juwai' => $path]])->saveQuietly();
            $made++;
        }

        return ['made' => $made, 'too_small' => $small];
    }

    /** The middle 4:3 of the image, at most 1600 × 1200, as JPEG; null when it's too small. */
    public static function crop(string $bytes): ?string
    {
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }
        $w = imagesx($image);
        $h = imagesy($image);
        [$cw, $ch] = $w * 3 > $h * 4 ? [(int) floor($h * 4 / 3), $h] : [$w, (int) floor($w * 3 / 4)];
        if ($cw < self::MIN_W || $ch < self::MIN_H) {
            return null;
        }
        $outW = min(1600, $cw);
        $outH = (int) round($outW * 3 / 4);
        $out = imagecreatetruecolor(max(1, $outW), max(1, $outH));
        imagecopyresampled($out, $image, 0, 0, (int) (($w - $cw) / 2), (int) (($h - $ch) / 2), $outW, $outH, $cw, $ch);
        ob_start();
        imagejpeg($out, null, 85);

        return (string) ob_get_clean();
    }
}
