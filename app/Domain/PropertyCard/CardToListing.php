<?php

namespace App\Domain\PropertyCard;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaLibrary;
use App\Domain\Listing\Models\Listing;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Use it in my listing (Sprint 72.7): the owner chooses photos, features, room sizes and what stays, and they go into
 * one of their draft listings. Prices, serial numbers and notes never go. A live listing is changed only through a draft.
 */
class CardToListing
{
    public const SIZES_HEADING = 'Room sizes';

    public const STAYS_HEADING = 'Included with the home';

    public function __construct(private readonly MediaLibrary $media, private readonly CardFiles $files) {}

    /** @return Collection<int, Listing> the owner's draft listings */
    public static function drafts(User $owner): Collection
    {
        return Listing::acrossAgencies()->where('seller_id', $owner->id)->where('status', ListingStatus::Draft->value)->latest('id')->get();
    }

    /**
     * @param  list<string>  $photoIds
     * @return array{photos: int, features: int, sizes: bool, stays: bool}
     */
    public function apply(PropertyCard $card, Listing $listing, User $by, array $photoIds, bool $features, bool $sizes, bool $stays): array
    {
        if ($listing->seller_id !== $card->owner_id || $listing->status !== ListingStatus::Draft) {
            throw new InvalidArgumentException('Only one of your own draft listings can take it.');
        }
        $added = 0;
        $photos = PropertyCardFile::query()->where('property_card_id', $card->id)->whereIn('kind', ['front', 'photo'])->whereIn('id', $photoIds)->get();
        foreach ($photos as $photo) {
            try {
                $this->media->addBytes($listing, $this->files->read($photo, 'large'), 'property-card.jpg', MediaType::Photo, $by, mime: 'image/jpeg', extension: 'jpg', refuseRepeats: true);
                $added++;
            } catch (ValidationException|InvalidArgumentException) {
                // the listing is full, or the photo is there already: skip it
            }
        }

        $newFeatures = 0;
        if ($features && ($card->features ?? []) !== []) {
            $allowed = array_keys(array_merge(...array_values((array) config('listing.features'))));
            $current = (array) ($listing->features ?? []);
            $merged = array_values(array_unique([...$current, ...array_intersect($card->features ?? [], $allowed)]));
            $newFeatures = count($merged) - count($current);
            $listing->features = $merged;
        }

        $description = (string) ($listing->description ?? '');
        $rooms = $card->rooms()->get();
        if ($sizes) {
            $lines = $rooms->map(function (PropertyCardRoom $r): ?string {
                $area = $r->area();
                if ($area === null) {
                    return null;
                }
                $dims = $r->long_m !== null && $r->wide_m !== null ? self::num($r->long_m).' × '.self::num($r->wide_m).' m, ' : '';

                return $r->label().': '.$dims.self::num($area).' m²';
            })->filter()->values()->all();
            $description = self::block($description, self::SIZES_HEADING, array_values(array_map('strval', $lines)));
        }
        if ($stays) {
            $lines = PropertyCardThing::query()->where('property_card_id', $card->id)->where('stays', true)->orderBy('id')->get()
                ->map(fn (PropertyCardThing $t) => trim($t->name.($t->brand !== null ? ' ('.trim($t->brand.' '.($t->model ?? '')).')' : '')))->values()->all();
            $description = self::block($description, self::STAYS_HEADING, array_values(array_map('strval', $lines)));
        }
        $listing->description = $description === '' ? null : $description;
        $listing->save();

        return ['photos' => $added, 'features' => $newFeatures, 'sizes' => $sizes, 'stays' => $stays];
    }

    /**
     * Puts a paragraph "Heading: a, b, c" into the description, replacing the one made last time.
     *
     * @param  list<string>  $lines
     */
    public static function block(string $description, string $heading, array $lines): string
    {
        $paragraphs = preg_split('/\n\s*\n/', trim($description)) ?: [];
        $paragraphs = array_values(array_filter($paragraphs, fn (string $p) => $p !== '' && ! str_starts_with(trim($p), $heading.':')));
        if ($lines !== []) {
            $paragraphs[] = $heading.': '.implode('; ', $lines).'.';
        }

        return implode("\n\n", $paragraphs);
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
