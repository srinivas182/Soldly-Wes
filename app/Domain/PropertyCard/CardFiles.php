<?php

namespace App\Domain\PropertyCard;

use App\Domain\Listing\Media\ImageProcessor;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Photos and files of a Property Card (Sprint 72.1). Each photo is re-encoded (which takes the place and camera out),
 * kept in two sizes, encrypted and stored on the private disk in Sydney. Never on a public address: the app reads it
 * back for the owner only.
 */
class CardFiles
{
    /** The sizes kept: large for the card, thumb for tiles. */
    public const SIZES = ['large', 'thumb'];

    public function __construct(private readonly ImageProcessor $images) {}

    public function storePhoto(PropertyCard $card, string $bytes, string $kind, ?PropertyCardRoom $room = null): PropertyCardFile
    {
        $processed = $this->images->process($bytes, false);
        $disk = self::disk();
        $paths = [];
        $base = 'property-cards/'.$card->id.'/'.Str::lower((string) Str::ulid());
        foreach (self::SIZES as $size) {
            $paths[$size] = $base.'-'.$size.'.bin';
            Storage::disk($disk)->put($paths[$size], Crypt::encryptString($processed['variants'][$size]));
        }

        return PropertyCardFile::query()->create([
            'property_card_id' => $card->id,
            'property_card_room_id' => $room?->id,
            'kind' => $kind,
            'disk' => $disk,
            'paths' => $paths,
            'width' => $processed['width'],
            'height' => $processed['height'],
            'position' => $room !== null ? (int) PropertyCardFile::query()->where('property_card_room_id', $room->id)->max('position') + 1 : 0,
        ]);
    }

    public function read(PropertyCardFile $file, string $size): string
    {
        $path = $file->paths[$size] ?? $file->paths['large'] ?? null;
        abort_if($path === null, 404);

        return Crypt::decryptString((string) Storage::disk($file->disk)->get($path));
    }

    public function delete(PropertyCardFile $file): void
    {
        Storage::disk($file->disk)->delete(array_values($file->paths));
        $file->delete();
    }

    /** Every file of a card, from the disk too (the rows go with the card). */
    public function deleteAll(PropertyCard $card): void
    {
        foreach (PropertyCardFile::query()->where('property_card_id', $card->id)->get() as $file) {
            Storage::disk($file->disk)->delete(array_values($file->paths));
        }
        Storage::disk(self::disk())->deleteDirectory('property-cards/'.$card->id);
    }

    public static function disk(): string
    {
        return (string) config('compliance.vault.disk');
    }
}
