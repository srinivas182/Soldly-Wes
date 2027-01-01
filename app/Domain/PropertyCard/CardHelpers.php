<?php

namespace App\Domain\PropertyCard;

use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardLink;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Get help by link (Sprint 72.5). A helper sees the address and, for the chosen rooms only, the sizes, surfaces and
 * what they added themselves: never the owner's photos, prices, serial numbers, notes or other rooms. A helper fills in
 * only what is still empty, and everything they add is marked until the owner keeps or removes it.
 */
class CardHelpers
{
    /** What a helper may fill in on a room, when it is still empty. */
    public const FIELDS = ['long_m', 'wide_m', 'ceiling_m', 'area_m2', 'floor', 'walls', 'bench'];

    public function __construct(private readonly CardFiles $files) {}

    /** @param list<int> $roomIds */
    public function make(PropertyCard $card, string $name, string $role, array $roomIds, int $days): PropertyCardLink
    {
        $own = $card->rooms()->whereIn('id', $roomIds)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        if ($own === [] || count($own) !== count(array_unique($roomIds))) {
            throw new InvalidArgumentException('Choose at least one room of this home.');
        }
        $token = Str::random(40);

        return PropertyCardLink::query()->create([
            'property_card_id' => $card->id,
            'token_hash' => hash('sha256', $token),
            'token' => $token,
            'name' => $name,
            'role' => $role,
            'room_ids' => $own,
            'expires_at' => now()->addDays($days),
        ]);
    }

    /** The link for this token, live or not; null when there is none. */
    public static function find(string $token): ?PropertyCardLink
    {
        if (strlen($token) !== 40) {
            return null;
        }

        return PropertyCardLink::query()->where('token_hash', hash('sha256', $token))->first();
    }

    public static function url(PropertyCardLink $link): string
    {
        return route('card-help.show', ['token' => $link->token]);
    }

    public function end(PropertyCardLink $link): void
    {
        $link->update(['ended_at' => now()]);
    }

    public static function room(PropertyCardLink $link, int $roomId): PropertyCardRoom
    {
        abort_unless(in_array($roomId, $link->room_ids, true), 404);
        $room = PropertyCardRoom::query()->where('property_card_id', $link->property_card_id)->whereKey($roomId)->first();
        abort_if($room === null, 404);

        return $room;
    }

    /**
     * A helper's sizes and surfaces: only into empty fields, each marked with their link.
     *
     * @param  array<string, mixed>  $data
     * @return list<string> the fields filled in
     */
    public function fill(PropertyCardLink $link, PropertyCardRoom $room, array $data): array
    {
        $marks = $room->helper_fields ?? [];
        $filled = [];
        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
                continue;
            }
            $current = $room->getAttribute($field);
            $ours = ($marks[$field] ?? null) === $link->id;
            if ($current !== null && $current !== '' && ! $ours) {
                continue; // the owner's own word stays
            }
            $room->setAttribute($field, $data[$field]);
            $marks[$field] = $link->id;
            $filled[] = $field;
        }
        $room->helper_fields = $marks === [] ? null : $marks;
        $room->save();

        return $filled;
    }

    /** The owner keeps what a helper added: the mark goes, the thing stays. */
    public function keep(PropertyCard $card, string $type, int|string $id, ?string $field = null): void
    {
        match ($type) {
            'file' => $this->ownFile($card, (string) $id)->update(['added_by_link_id' => null]),
            'thing' => $this->ownThing($card, (int) $id)->update(['added_by_link_id' => null]),
            'field' => $this->unmark($this->ownRoom($card, (int) $id), (string) $field, false),
            default => abort(422),
        };
    }

    /** The owner removes what a helper added. */
    public function remove(PropertyCard $card, string $type, int|string $id, ?string $field = null): void
    {
        match ($type) {
            'file' => $this->files->delete($this->ownFile($card, (string) $id)),
            'thing' => $this->ownThing($card, (int) $id)->delete(),
            'field' => $this->unmark($this->ownRoom($card, (int) $id), (string) $field, true),
            default => abort(422),
        };
    }

    private function unmark(PropertyCardRoom $room, string $field, bool $clear): void
    {
        $marks = $room->helper_fields ?? [];
        abort_unless(in_array($field, self::FIELDS, true) && array_key_exists($field, $marks), 404);
        unset($marks[$field]);
        if ($clear) {
            $room->setAttribute($field, null);
        }
        $room->helper_fields = $marks === [] ? null : $marks;
        $room->save();
    }

    private function ownFile(PropertyCard $card, string $id): PropertyCardFile
    {
        $file = PropertyCardFile::query()->whereKey($id)->where('property_card_id', $card->id)->whereNotNull('added_by_link_id')->first();
        abort_if($file === null, 404);

        return $file;
    }

    private function ownThing(PropertyCard $card, int $id): PropertyCardThing
    {
        $thing = PropertyCardThing::query()->whereKey($id)->where('property_card_id', $card->id)->whereNotNull('added_by_link_id')->first();
        abort_if($thing === null, 404);

        return $thing;
    }

    private function ownRoom(PropertyCard $card, int $id): PropertyCardRoom
    {
        $room = PropertyCardRoom::query()->whereKey($id)->where('property_card_id', $card->id)->first();
        abort_if($room === null, 404);

        return $room;
    }
}
