<?php

namespace App\Domain\PropertyCard;

use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Features\FeatureManager;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Property Cards (Sprint 72.1): start one from the seller's listing or an address, with the first rooms there at
 * once; work out how much is done and what comes next; take a home away with every file.
 */
class PropertyCards
{
    public const FEATURE = 'property_card';

    public function __construct(private readonly CardFiles $files, private readonly AuditLogger $audit) {}

    public static function on(): bool
    {
        return app(FeatureManager::class)->enabled(self::FEATURE);
    }

    /**
     * The card for the person working on it, or 404 for anyone else (staff and HQ too): its owner, or
     * (Sprint 72.8) the agent who started it at an appraisal, only until the owner takes it.
     */
    public static function ownedBy(User $user, string $id): PropertyCard
    {
        $card = PropertyCard::query()->whereKey($id)
            ->where(fn ($q) => $q->where('owner_id', $user->id)
                ->orWhere(fn ($q) => $q->whereNull('owner_id')->whereNull('claimed_at')->where('agent_id', $user->id)))
            ->first();
        abort_if($card === null, 404);

        return $card;
    }

    /** Only the owner (Sprint 72.8): helpers, the PDF, the listing and SRE are never for the agent. */
    public static function ownerOnly(User $user, string $id): PropertyCard
    {
        $card = PropertyCard::query()->whereKey($id)->where('owner_id', $user->id)->first();
        abort_if($card === null, 404);

        return $card;
    }

    public function fromListing(User $owner, Listing $listing): PropertyCard
    {
        $commercial = $listing->category === PropertyCategory::Commercial;

        return $this->start($owner, [
            'listing_id' => $listing->id,
            'category' => $commercial ? 'commercial' : 'residential',
            'property_type' => CardChoices::FROM_LISTING[$listing->property_type] ?? ($commercial ? 'office' : 'other'),
            'unit_number' => $listing->unit_number,
            'street_number' => $listing->street_number,
            'street_name' => (string) $listing->street_name,
            'suburb' => (string) $listing->suburb_name,
            'state' => (string) $listing->state,
            'postcode' => (string) $listing->postcode,
            'beds' => $listing->bedrooms,
            'baths' => $listing->bathrooms,
            'cars' => $listing->car_spaces,
            'land_m2' => $listing->land_area !== null && ($listing->land_area_unit ?? 'sqm') === 'sqm' ? (float) $listing->land_area : null,
            'house_m2' => $listing->building_area !== null ? (float) $listing->building_area : null,
        ]);
    }

    /** @param array<string, mixed> $details */
    public function start(User $owner, array $details): PropertyCard
    {
        return $this->startFor($owner, $details, $owner);
    }

    /**
     * A new card with its first rooms. No owner yet when an agent starts it at an appraisal (Sprint 72.8).
     *
     * @param  array<string, mixed>  $details
     */
    public function startFor(?User $owner, array $details, User $by): PropertyCard
    {
        return DB::transaction(function () use ($owner, $details, $by): PropertyCard {
            $card = PropertyCard::query()->create([...$details, 'owner_id' => $owner?->id]);
            foreach ($this->firstRooms($card) as $i => $kind) {
                PropertyCardRoom::query()->create(['property_card_id' => $card->id, 'kind' => $kind, 'position' => $i]);
            }
            $this->audit->log('property_card.started', null, [], ['card' => $card->id, 'rooms' => $card->rooms()->count()], $by);

            return $card;
        });
    }

    /**
     * The rooms a new card starts with, from the number of bedrooms and bathrooms, so nobody starts with an empty page.
     *
     * @return list<string>
     */
    public function firstRooms(PropertyCard $card): array
    {
        if ($card->category === 'commercial') {
            return ['Entrance', 'Office', 'Boardroom', 'Kitchen', 'Bathroom', 'Storage'];
        }
        $beds = max(1, min(8, (int) ($card->beds ?? 1)));
        $baths = max(1, min(5, (int) ($card->baths ?? 1)));
        $rooms = ['Entrance', 'Living', 'Kitchen', 'Primary bedroom'];
        for ($i = 2; $i <= $beds; $i++) {
            $rooms[] = 'Bedroom';
        }
        for ($i = 1; $i <= $baths; $i++) {
            $rooms[] = 'Bathroom';
        }
        $rooms[] = 'Laundry';

        return $rooms;
    }

    /**
     * What each room still needs: a photo, the size, the floor.
     *
     * @return list<string>
     */
    public static function missing(PropertyCardRoom $room, int $photos): array
    {
        $missing = [];
        if ($photos === 0) {
            $missing[] = 'photo';
        }
        if ($room->area() === null) {
            $missing[] = 'size';
        }
        if ($room->floor === null || $room->floor === '') {
            $missing[] = 'floor';
        }

        return $missing;
    }

    /**
     * How much is done, and the one thing to do next.
     *
     * @return array{percent: int, done: int, of: int, next: array{title: string, hint: string, room_id: int|null}|null}
     */
    public function progress(PropertyCard $card): array
    {
        $rooms = $card->rooms()->withCount('photos')->get();
        $of = 1 + 3 * $rooms->count();
        $done = $card->front_file_id !== null ? 1 : 0;
        $next = $card->front_file_id === null ? ['title' => 'Add a photo of the front', 'hint' => 'It shows at the top of your card', 'room_id' => null] : null;
        foreach ($rooms as $room) {
            $missing = self::missing($room, (int) $room->getAttribute('photos_count'));
            $done += 3 - count($missing);
            if ($next === null && $missing !== []) {
                $next = ['title' => 'Next: '.$room->label(), 'hint' => self::hint($missing), 'room_id' => $room->id];
            }
        }

        return ['percent' => (int) floor(100 * $done / $of), 'done' => $done, 'of' => $of, 'next' => $next];
    }

    /** @param list<string> $missing */
    public static function hint(array $missing): string
    {
        $words = ['photo' => 'a photo', 'size' => 'the size', 'floor' => 'the floor'];
        $parts = array_map(fn (string $m) => $words[$m], $missing);
        $last = array_pop($parts);

        return 'Add '.($parts === [] ? $last : implode(', ', $parts).' and '.$last);
    }

    /** The owner takes the home away: the card, its rooms and every file go. */
    public function remove(PropertyCard $card, ?User $by = null): void
    {
        $this->files->deleteAll($card);
        $this->audit->log('property_card.removed', null, ['card' => $card->id], [], $by); // no address kept
        $card->delete();
    }

    /** The account is closed: every card of that owner goes, with its files. */
    public function forgetOwner(User $owner): void
    {
        foreach (PropertyCard::query()->where('owner_id', $owner->id)->get() as $card) {
            $this->files->deleteAll($card);
            $card->delete();
        }
    }
}
