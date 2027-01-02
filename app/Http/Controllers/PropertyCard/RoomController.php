<?php

namespace App\Http\Controllers\PropertyCard;

use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\PropertyCard\CardChoices;
use App\Domain\PropertyCard\CardFiles;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardLink;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\PropertyCards;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** One room of a Property Card (Sprint 72.2): photos, size, surfaces and more. Owner only; everyone else gets 404. */
class RoomController extends Controller
{
    public function __construct(private readonly CardFiles $files) {}

    public function show(Request $request, string $card, int $room): Response
    {
        [$card, $room] = $this->find($request, $card, $room);
        $ids = $card->rooms()->pluck('id')->all();
        $at = (int) array_search($room->id, $ids, true);
        $photos = $room->photos()->get();
        $names = PropertyCardLink::query()->where('property_card_id', $card->id)->pluck('name', 'id')->all(); // Sprint 72.5: "Added by …"

        return Inertia::render('areas/seller/property-card/room', [
            'card' => ['id' => $card->id, 'short' => $card->shortAddress(), 'category' => $card->category,
                // Sprint 72.8: an agent holding the card works in their own back office
                'shell' => $card->heldByAgent() ? ((($u = $request->user()) instanceof User && app(AreaResolver::class)->canUse($u, Area::Agent) ? 'agent' : 'agency')) : 'seller'],
            'room' => [
                'id' => $room->id, 'kind' => $room->kind, 'label' => $room->label(),
                'long_m' => $room->long_m, 'wide_m' => $room->wide_m, 'ceiling_m' => $room->ceiling_m, 'area_m2' => $room->area_m2, 'area' => $room->area(),
                'floor' => $room->floor, 'walls' => $room->walls, 'bench' => $room->bench,
                'heating' => $room->heating ?? [], 'window_type' => $room->window_type, 'window_cover' => $room->window_cover,
                'window_size' => $room->window_size, 'window_locks' => $room->window_locks, 'ceiling' => $room->ceiling,
                'storage' => $room->storage, 'extras' => $room->extras ?? [], 'notes' => $room->notes,
                'has_bench' => in_array($room->kind, CardChoices::WITH_BENCH, true),
                'missing' => PropertyCards::missing($room, $photos->count()),
                'helper_fields' => array_map(fn ($id) => $names[$id] ?? 'a helper', $room->helper_fields ?? []),
            ],
            'photos' => $photos->map(fn (PropertyCardFile $f) => [
                'id' => $f->id,
                'added_by' => $f->added_by_link_id !== null ? ($names[$f->added_by_link_id] ?? 'a helper') : null,
                'large' => route('seller.property-card.file', ['card' => $card->id, 'file' => $f->id, 'size' => 'large']),
                'thumb' => route('seller.property-card.file', ['card' => $card->id, 'file' => $f->id, 'size' => 'thumb']),
                'caption' => $f->caption, 'note' => $f->note, // Sprint 76.1
            ])->values(),
            'things' => $card->things()->where('property_card_room_id', $room->id)->get()->map(fn ($t) => [...ThingController::payload($t, $card->id), 'added_by' => $t->added_by_link_id !== null ? ($names[$t->added_by_link_id] ?? 'a helper') : null])->values(),
            'place' => ['at' => $at + 1, 'of' => count($ids), 'prev' => $ids[$at - 1] ?? null, 'next' => $ids[$at + 1] ?? null],
            'choices' => [
                'floors' => CardChoices::FLOORS, 'walls' => CardChoices::WALLS, 'benches' => CardChoices::BENCHES, 'ceilings' => CardChoices::CEILINGS,
                'windows' => CardChoices::WINDOWS, 'covers' => CardChoices::WINDOW_COVERS, 'heating' => CardChoices::HEATING,
                'maxExtras' => CardChoices::MAX_EXTRAS, 'maxPhotos' => CardChoices::MAX_ROOM_PHOTOS,
                'powerSources' => CardChoices::POWER_SOURCES, 'things' => CardChoices::THINGS,
            ],
        ]);
    }

    /** Saves by itself: the page sends the whole room after each change. */
    public function update(Request $request, string $card, int $room): RedirectResponse
    {
        [, $room] = $this->find($request, $card, $room);
        $surface = ['nullable', 'string', 'max:60'];
        $data = $request->validate([
            'long_m' => ['nullable', 'numeric', 'min:0.3', 'max:100'],
            'wide_m' => ['nullable', 'numeric', 'min:0.3', 'max:100'],
            'ceiling_m' => ['nullable', 'numeric', 'min:1.5', 'max:12'],
            'area_m2' => ['nullable', 'numeric', 'min:0.5', 'max:5000'],
            'floor' => $surface, 'walls' => $surface, 'bench' => $surface, 'ceiling' => $surface,
            'heating' => ['nullable', 'array', 'max:7'], 'heating.*' => ['string', 'max:60'],
            'window_type' => $surface, 'window_cover' => $surface,
            'window_size' => ['nullable', 'string', 'max:60'],
            'window_locks' => ['nullable', 'boolean'],
            'storage' => ['nullable', 'string', 'max:200'],
            'extras' => ['nullable', 'array', 'max:'.CardChoices::MAX_EXTRAS],
            'extras.*.name' => ['required', 'string', 'max:60'],
            'extras.*.value' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['extras.max' => 'A room takes '.CardChoices::MAX_EXTRAS.' of your own lines at most.']);
        if (array_key_exists('extras', $data) && is_array($data['extras'])) {
            $data['extras'] = array_values(array_map(fn (array $e) => ['name' => trim((string) $e['name']), 'value' => trim((string) ($e['value'] ?? ''))], $data['extras']));
        }
        $room->update($data);

        return back();
    }

    public function photos(Request $request, string $card, int $room): RedirectResponse
    {
        [$card, $room] = $this->find($request, $card, $room);
        $request->validate(['photos' => ['required', 'array', 'max:'.CardChoices::MAX_ROOM_PHOTOS], 'photos.*' => ['file', 'image', 'max:20480']]);
        $room_left = CardChoices::MAX_ROOM_PHOTOS - $room->photos()->count();
        if (count($request->file('photos')) > $room_left) {
            throw ValidationException::withMessages(['photos' => 'A room holds '.CardChoices::MAX_ROOM_PHOTOS.' photos. You can add '.max(0, $room_left).' more.']);
        }
        foreach ($request->file('photos') as $photo) {
            try {
                $this->files->storePhoto($card, (string) file_get_contents($photo->getRealPath()), 'photo', $room);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['photos' => $e->getMessage()]);
            }
        }

        return back()->with('status', 'Saved');
    }

    public function removePhoto(Request $request, string $card, int $room, string $file): RedirectResponse
    {
        [, $room] = $this->find($request, $card, $room);
        $row = PropertyCardFile::query()->whereKey($file)->where('property_card_room_id', $room->id)->first();
        abort_if($row === null, 404);
        $this->files->delete($row);

        return back()->with('status', 'Photo removed');
    }

    /** A copy of the room: size and surfaces yes, photos and notes no. */
    public function copy(Request $request, string $card, int $room): RedirectResponse
    {
        [$card, $room] = $this->find($request, $card, $room);
        abort_if($card->rooms()->count() >= 60, 422, 'A card holds 60 rooms at most.');
        $copy = PropertyCardRoom::query()->create([
            ...$room->only(PropertyCardRoom::COPIED),
            'property_card_id' => $card->id,
            'kind' => $room->kind,
            'position' => (int) $card->rooms()->max('position') + 1,
        ]);

        return redirect()->route('seller.property-card.rooms.show', ['card' => $card->id, 'room' => $copy->id])->with('status', 'A copy of '.$room->label().' with its size and surfaces. Add its photos.');
    }

    /** @return array{0: PropertyCard, 1: PropertyCardRoom} */
    private function find(Request $request, string $card, int $room): array
    {
        abort_unless(PropertyCards::on(), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 404);
        $card = PropertyCards::ownedBy($user, $card);
        $row = PropertyCardRoom::query()->where('property_card_id', $card->id)->whereKey($room)->first();
        abort_if($row === null, 404);

        return [$card, $row];
    }
}
