<?php

namespace App\Domain\Listing\Media;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Photo coaching. The checker model labels each photo by room and looks for privacy problems;
 * the rest (the shot list buyers expect, the recommended order and the cover suggestion) is plain
 * rules on those labels, so it also works when a person sets the rooms. Coaching never changes a
 * photo and does not count against the seller's AI requests.
 */
class PhotoCoach
{
    public const KIND = 'photo_coach';

    /** Room labels, in the order buyers expect to see them after the cover photo. */
    public const ROOMS = [
        'exterior' => 'Front of the property',
        'living' => 'Living area',
        'kitchen' => 'Kitchen',
        'dining' => 'Dining area',
        'bathroom' => 'Bathroom',
        'bedroom' => 'Bedroom',
        'study' => 'Study',
        'laundry' => 'Laundry',
        'interior' => 'Inside the premises',
        'outdoor' => 'Outdoor area',
        'view' => 'View',
        'land' => 'The land',
        'street' => 'Street or area',
        'other' => 'Other',
    ];

    /** How a missing shot is named in tips ("Add a photo of ..."). */
    public const SHOT_NAMES = [
        'exterior' => 'the front of the property',
        'living' => 'the living area',
        'kitchen' => 'the kitchen',
        'bathroom' => 'the bathroom',
        'bedroom' => 'a bedroom',
        'interior' => 'the inside of the premises',
        'land' => 'the land',
    ];

    /** Privacy problems the model may flag, with the tip shown to the seller. */
    public const PRIVACY = [
        'faces' => 'People can be seen. Retake it without people, or ask before using it.',
        'number_plate' => 'A car number plate can be read. Retake it or move the car.',
        'house_number' => 'Your house number can be seen, but you chose to hide the street address.',
        'personal_items' => 'Personal items show (family photos, mail, documents, names). Put them away and retake it.',
    ];

    /** Rooms a good gallery shows first; anything with problems goes last. */
    private const COVER_ROOMS = ['exterior', 'living', 'land', 'view', 'outdoor', 'kitchen'];

    private const RULES = <<<'TXT'
You look at one photo from an Australian property listing and describe only what is in it.

Return JSON only: {"room": "...", "confidence": 0-100, "privacy": [...]}
- "room": exactly one of: exterior (the front or outside of the building), living, kitchen, dining, bathroom (including ensuite and toilet), bedroom, study, laundry, interior (inside a shop, office, warehouse or other commercial space), outdoor (garden, deck, pool, yard, balcony), view, land (vacant land or acreage), street (the street, nearby park or local area), other.
- "confidence": how sure you are of the room, 0 to 100.
- "privacy": any of these that are clearly visible: "faces" (a person's face), "number_plate" (a readable car number plate), "house_number" (a readable street number on the property), "personal_items" (family photos, mail, documents, written names). Empty list if none.
TXT;

    public function __construct(private readonly AiClient $ai, private readonly MediaStore $store) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /** Label one photo and add any privacy warnings. Runs once per photo. */
    public function coach(ListingMedia $photo): void
    {
        if ($photo->type !== MediaType::Photo || $photo->coached_at !== null || ! $this->ai->available()) {
            return;
        }
        $listing = $photo->listing;
        $bytes = $this->store->get($photo->variant_paths['medium'] ?? (string) $photo->path);
        if ($listing === null || $bytes === null) {
            return;
        }

        try {
            $result = $this->ai->complete((string) config('ai.models.checker'), self::RULES, [
                ['type' => 'image', 'media_type' => 'image/jpeg', 'data' => base64_encode($bytes)],
                ['type' => 'text', 'text' => 'Describe this photo.'],
            ], 200);
            $json = $result->json();
        } catch (AiException $e) {
            Log::warning('Photo coaching failed', ['media' => $photo->id, 'error' => $e->getMessage()]);

            return; // the seller can still label the room by hand; we try again on the next upload
        }

        $room = is_string($json['room'] ?? null) && isset(self::ROOMS[$json['room']]) ? $json['room'] : 'other';
        $confidence = max(0, min(100, (int) ($json['confidence'] ?? 0)));
        $privacy = [];
        foreach ((array) ($json['privacy'] ?? []) as $flag) {
            if (is_string($flag) && isset(self::PRIVACY[$flag]) && ($flag !== 'house_number' || ! $listing->display_street_address)) {
                $privacy[$flag] = ['key' => 'privacy_'.$flag, 'message' => self::PRIVACY[$flag]];
            }
        }

        $checks = array_values(array_filter($photo->checks ?? [], fn (array $c) => ! str_starts_with($c['key'], 'privacy_')));
        $photo->forceFill([
            'room' => $photo->room ?? $room, // never overwrite a room a person chose
            'room_confidence' => $photo->room === null ? $confidence : $photo->room_confidence,
            'checks' => [...$checks, ...array_values($privacy)],
            'coached_at' => now(),
        ])->save();

        $this->frontAsCover($photo->refresh());

        DB::table('listing_ai_generations')->insert([
            'listing_id' => $listing->id,
            'user_id' => null,
            'kind' => self::KIND,
            'model' => $result->model,
            'input' => json_encode(['photo' => $photo->id]),
            'output' => json_encode(['room' => $room, 'confidence' => $confidence, 'privacy' => array_keys($privacy)]),
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The front of the property becomes the cover (Sprint 71.2, Wes's minutes of 31 Dec 2026), unless the seller has put
     * the photos in their own order, or the cover is already a clean photo of the front.
     */
    private function frontAsCover(ListingMedia $photo): void
    {
        $listing = $photo->listing;
        if ($listing === null || $listing->photos_arranged || $photo->room !== 'exterior' || $photo->is_hero) {
            return;
        }
        $photos = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->get();
        $hero = $photos->first(fn (ListingMedia $p) => $p->is_hero);
        $clean = fn (ListingMedia $p): bool => ! collect($p->checks ?? [])->contains(fn (array $c) => in_array($c['key'], ['too_small', 'duplicate', 'dark', 'blurry'], true));
        if ($hero !== null && $hero->room === 'exterior' && $clean($hero)) {
            return;
        }
        if (! $clean($photo)) {
            return;
        }
        $others = array_values(array_map('intval', $photos->reject(fn (ListingMedia $p) => $p->id === $photo->id)->pluck('id')->all()));
        app(MediaLibrary::class)->reorder($listing, MediaType::Photo, [$photo->id, ...$others]);
    }

    /**
     * The rooms buyers expect for this kind of property.
     *
     * @return list<string>
     */
    public function expected(Listing $listing): array
    {
        return match ($listing->category) {
            PropertyCategory::Land => ['land'],
            PropertyCategory::Commercial, PropertyCategory::Business => ['exterior', 'interior'],
            default => (int) $listing->bedrooms > 0
                ? ['exterior', 'living', 'kitchen', 'bathroom', 'bedroom']
                : ['exterior', 'living', 'kitchen', 'bathroom'],
        };
    }

    /**
     * Everything the studio shows: the shot list, whether the order could be better, the
     * suggested cover and whether coaching is still running.
     *
     * @return array{rooms: array<string, string>, shots: list<array{room: string, label: string, done: bool}>, missing: list<string>, recommended: list<int>, reorder: bool, cover: int|null, pending: bool}
     */
    public function summary(Listing $listing): array
    {
        $photos = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->get();
        $have = $photos->pluck('room')->filter()->unique()->all();
        $labelled = $have !== [];

        $shots = [];
        $missing = [];
        foreach ($this->expected($listing) as $room) {
            $done = in_array($room, $have, true);
            $shots[] = ['room' => $room, 'label' => self::ROOMS[$room], 'done' => $done];
            if (! $done && $labelled) {
                $missing[] = self::SHOT_NAMES[$room] ?? strtolower(self::ROOMS[$room]);
            }
        }

        $recommended = $this->recommendedOrder($listing);
        $current = array_values(array_map('intval', $photos->pluck('id')->all()));

        return [
            'rooms' => self::ROOMS,
            'shots' => $labelled ? $shots : [],
            'missing' => $missing,
            'recommended' => $recommended,
            'reorder' => $labelled && $recommended !== $current,
            'cover' => $labelled ? ($recommended[0] ?? null) : null,
            'pending' => $this->ai->available() && $photos->contains(fn (ListingMedia $p) => $p->coached_at === null && $p->room === null),
        ];
    }

    /**
     * Photo ids in the order the portals advise: the best cover photo first, then living,
     * kitchen, bathroom, bedrooms and outside. Photos with problems go to the end. Photos of the
     * same room keep the seller's order.
     *
     * @return list<int>
     */
    public function recommendedOrder(Listing $listing): array
    {
        $photos = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->get()->values();
        $rank = array_flip(array_keys(self::ROOMS));
        $problem = fn (ListingMedia $p): bool => collect($p->checks ?? [])->contains(fn (array $c) => in_array($c['key'], ['too_small', 'duplicate', 'dark', 'blurry'], true) || str_starts_with($c['key'], 'privacy_'));

        // Cover: the first clean photo of the most suitable room (the seller's own cover wins if it is clean).
        $cover = null;
        $hero = $photos->first(fn (ListingMedia $p) => $p->is_hero);
        if ($hero !== null && ! $problem($hero) && in_array($hero->room, self::COVER_ROOMS, true)) {
            $cover = $hero;
        }
        foreach (self::COVER_ROOMS as $room) {
            $cover ??= $photos->first(fn (ListingMedia $p) => $p->room === $room && ! $problem($p));
        }

        $rest = [];
        foreach ($photos as $index => $photo) {
            if ($cover !== null && $photo->id === $cover->id) {
                continue;
            }
            $rest[] = ['id' => $photo->id, 'key' => [$problem($photo) ? 1 : 0, $rank[$photo->room ?? 'other'], $index]];
        }
        usort($rest, fn (array $a, array $b) => $a['key'] <=> $b['key']);

        $ids = array_map(fn (array $r) => (int) $r['id'], $rest);

        return $cover !== null ? [(int) $cover->id, ...$ids] : $ids;
    }
}
