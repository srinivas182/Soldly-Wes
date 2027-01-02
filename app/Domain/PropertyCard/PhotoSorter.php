<?php

namespace App\Domain\PropertyCard;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Add all your photos" on the Property Card (Sprint 76.1, minutes of 2 Jan 2027). The owner drops every photo at once;
 * the AI suggests each one's room (one the card has, or a new one of a kind the card offers), a short caption and a note
 * of what it can see, and whether it shows an appliance's label. Nothing moves until the owner confirms: the photos wait
 * as unsorted, with the suggestions, and "Put them in their rooms" moves them. Without AI the photos still wait there and
 * the owner picks each room.
 */
final class PhotoSorter
{
    /** Photos in one AI request: one upload from the page. */
    public const BATCH = 8;

    /** Photos that can wait unsorted at once. */
    public const MAX_WAITING = 80;

    /** Photos one helper's link can send with "all at once" (Sprint 76.3). */
    public const MAX_PER_LINK = 80;

    private const RULES = <<<'TXT'
You sort the photos of one home (or business premises) into its rooms for the owner's private record of the property.
For each photo, choose the room it shows: one of the card's rooms by its id, or, when none fits, "new:" followed by one of
the room kinds offered (for example "new:Laundry"). Several photos can show the same room. When two rooms of the same kind
exist (two bedrooms), keep photos that look like the same room together and spread different-looking rooms across them.
Also give a caption (at most 8 words, the room and what the photo shows, e.g. "Kitchen, island bench and cooktop") and a
note (at most 25 words) of what is clearly visible about the property itself: layout, finishes, fixtures, built-in
appliances, heating and cooling, window coverings, and condition only when it is plain. Describe the home, never the
furniture, decor or belongings in it (sofas, chairs, tables, beds, cushions, artwork, rugs, pot plants): they are not part
of the property. Never describe people, documents, screens or valuables. Say "label": true when the photo is mainly an appliance's rating or model label, and name the appliance.

Reply with JSON only:
{"photos": [{"photo": 1, "room": "<room id>" or "new:<kind>", "caption": "...", "note": "...", "label": false, "appliance": null}]}
TXT;

    public function __construct(private readonly AiClient $ai, private readonly CardFiles $files) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /**
     * Stores up to BATCH uploaded photos as unsorted and asks the AI where each goes. Returns the stored files.
     *
     * @param  list<string>  $photos  the bytes of each photo
     * @param  int|null  $linkId  the helper's link that sent them, if any
     * @return list<PropertyCardFile>
     *
     * @throws ValidationException
     */
    public function add(PropertyCard $card, array $photos, ?int $linkId = null): array
    {
        if ($linkId !== null && PropertyCardFile::query()->where('added_by_link_id', $linkId)->count() + count($photos) > self::MAX_PER_LINK) {
            throw ValidationException::withMessages(['photos' => 'This link can send up to '.self::MAX_PER_LINK.' photos. Ask the owner for a new link to send more.']);
        }
        $waiting = PropertyCardFile::query()->where('property_card_id', $card->id)->where('kind', PropertyCardFile::UNSORTED)->count();
        if ($waiting + count($photos) > self::MAX_WAITING) {
            throw ValidationException::withMessages(['photos' => 'Up to '.self::MAX_WAITING.' photos can wait to be sorted. Put these in their rooms first, then add more.']);
        }
        $stored = [];
        foreach (array_slice($photos, 0, self::BATCH) as $bytes) {
            try {
                $file = $this->files->storePhoto($card, $bytes, PropertyCardFile::UNSORTED);
                if ($linkId !== null) { // a photographer's or helper's photos say who sent them (Sprint 76.3)
                    $file->forceFill(['added_by_link_id' => $linkId])->save();
                }
                $stored[] = $file;
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['photos' => $e->getMessage()]);
            }
        }
        if ($this->ai->available() && $stored !== []) {
            $this->suggest($card, collect($stored));
        }

        return $stored;
    }

    /**
     * Asks the AI for a room, caption and note for each photo; a failure leaves them for the owner to place.
     *
     * @param  Collection<int, PropertyCardFile>  $files
     */
    public function suggest(PropertyCard $card, Collection $files): void
    {
        $rooms = $card->rooms()->orderBy('position')->get();
        $kinds = CardChoices::rooms($card->category);
        $content = [];
        $n = 0;
        $byNumber = [];
        foreach ($files as $file) {
            /** @var PropertyCardFile $file */
            $n++;
            $byNumber[$n] = $file;
            $content[] = ['type' => 'text', 'text' => "Photo {$n}:"];
            $content[] = ['type' => 'image', 'media_type' => 'image/jpeg', 'data' => base64_encode($this->files->read($file, 'large'))];
        }
        $content[] = ['type' => 'text', 'text' => "The card's rooms (id and name):\n"
            .json_encode($rooms->map(fn (PropertyCardRoom $r) => ['id' => (string) $r->id, 'name' => $r->label()])->values()->all(), JSON_UNESCAPED_UNICODE)
            ."\n\nRoom kinds that can be added: ".implode(', ', $kinds)];

        try {
            $json = $this->ai->complete((string) config('ai.models.checker'), self::RULES, $content, 2000)->json();
        } catch (AiException $e) {
            report($e);

            return;
        }
        $ids = $rooms->pluck('id')->map(fn ($id) => (string) $id)->all();
        DB::transaction(function () use ($json, $byNumber, $ids, $kinds): void {
            foreach ((array) ($json['photos'] ?? []) as $s) {
                $file = is_array($s) && is_numeric($s['photo'] ?? null) ? ($byNumber[(int) $s['photo']] ?? null) : null;
                if (! $file instanceof PropertyCardFile) {
                    continue;
                }
                $room = is_string($s['room'] ?? null) || is_int($s['room'] ?? null) ? (string) $s['room'] : '';
                if (! in_array($room, $ids, true)) {
                    $kind = Str::after($room, 'new:');
                    $room = str_starts_with($room, 'new:') && in_array($kind, $kinds, true) ? 'new:'.$kind : null;
                }
                $file->forceFill([
                    'suggested_room' => $room,
                    'caption' => self::clean($s['caption'] ?? null, 80),
                    'note' => self::clean($s['note'] ?? null, 240),
                    'shows_label' => ($s['label'] ?? false) === true,
                    'appliance' => self::clean($s['appliance'] ?? null, 60),
                    'sorted_at' => now(),
                ])->save();
            }
        });
    }

    /**
     * The owner confirms: each photo goes to a room (one of the card's, or a new one), with its caption and note, or is
     * removed. Rooms that would pass the photo limit keep the rest waiting.
     *
     * @param  list<array{file: string, room: string, caption?: string|null, note?: string|null}>  $items
     * @return array{placed: int, removed: int, new_rooms: list<string>, full: list<string>}
     */
    public function place(PropertyCard $card, array $items): array
    {
        $out = ['placed' => 0, 'removed' => 0, 'new_rooms' => [], 'full' => []];
        $kinds = CardChoices::rooms($card->category);
        DB::transaction(function () use ($card, $items, $kinds, &$out): void {
            $created = [];
            foreach ($items as $item) {
                $file = PropertyCardFile::query()->whereKey($item['file'])->where('property_card_id', $card->id)->where('kind', PropertyCardFile::UNSORTED)->first();
                if ($file === null) {
                    continue;
                }
                if ($item['room'] === 'remove') {
                    $this->files->delete($file);
                    $out['removed']++;

                    continue;
                }
                $room = null;
                if (str_starts_with($item['room'], 'new:')) {
                    $kind = Str::after($item['room'], 'new:');
                    if (! in_array($kind, $kinds, true)) {
                        continue;
                    }
                    $room = $created[$kind] ??= tap(PropertyCardRoom::query()->create([
                        'property_card_id' => $card->id, 'kind' => $kind, 'position' => (int) $card->rooms()->max('position') + 1,
                    ]), function () use ($kind, &$out): void {
                        $out['new_rooms'][] = $kind;
                    });
                } elseif (ctype_digit($item['room'])) {
                    $room = PropertyCardRoom::query()->where('property_card_id', $card->id)->whereKey((int) $item['room'])->first();
                }
                if ($room === null) {
                    continue;
                }
                if ($room->photos()->count() >= CardChoices::MAX_ROOM_PHOTOS) {
                    $out['full'][] = $room->label();

                    continue;
                }
                $file->forceFill([
                    'kind' => 'photo',
                    'added_by_link_id' => null, // the owner has checked them, so they are the owner's now
                    'property_card_room_id' => $room->id,
                    'position' => (int) PropertyCardFile::query()->where('property_card_room_id', $room->id)->max('position') + 1,
                    'caption' => self::clean($item['caption'] ?? $file->caption, 80),
                    'note' => self::clean($item['note'] ?? $file->note, 240),
                ])->save();
                $room->touch();
                $out['placed']++;
            }
        });
        $out['full'] = array_values(array_unique($out['full']));

        return $out;
    }

    private static function clean(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = Str::limit(Str::squish(strip_tags($value)), $max, '');

        return $value === '' || strtolower($value) === 'null' ? null : $value;
    }
}
