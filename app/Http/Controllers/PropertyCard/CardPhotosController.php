<?php

namespace App\Http\Controllers\PropertyCard;

use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardLink;
use App\Domain\PropertyCard\PhotoSorter;
use App\Domain\PropertyCard\PropertyCards;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** "Add all your photos" on the Property Card (Sprint 76.1): upload in batches, AI suggests, the owner confirms. */
class CardPhotosController extends Controller
{
    public static function routes(): void
    {
        $id = '[0-9a-z]{26}';
        Route::post('property-card/{card}/photos/bulk', [self::class, 'add'])->where('card', $id)->middleware('throttle:30,1')->name('property-card.photos.bulk');
        Route::post('property-card/{card}/photos/place', [self::class, 'place'])->where('card', $id)->middleware('throttle:30,1')->name('property-card.photos.place');
    }

    public function __construct(private readonly PhotoSorter $sorter) {}

    /** One batch of photos from the page: stored as unsorted, with the AI's suggestions. */
    public function add(Request $request, string $card): JsonResponse
    {
        $model = $this->card($request, $card);
        $request->validate([
            'photos' => ['required', 'array', 'max:'.PhotoSorter::BATCH],
            'photos.*' => ['file', 'image', 'max:20480'],
        ], ['photos.max' => 'Send up to '.PhotoSorter::BATCH.' photos at a time.', 'photos.*.image' => 'Only photos can be added here.']);
        $bytes = array_map(fn ($f) => (string) file_get_contents($f->getRealPath()), $request->file('photos'));
        $stored = $this->sorter->add($model, array_values($bytes));

        return response()->json(['added' => count($stored), 'ai' => $this->sorter->available()]);
    }

    /** "Put them in their rooms". */
    public function place(Request $request, string $card): RedirectResponse
    {
        $model = $this->card($request, $card);
        $data = $request->validate([
            'items' => ['required', 'array', 'max:'.PhotoSorter::MAX_WAITING],
            'items.*.file' => ['required', 'string', 'size:26'],
            'items.*.room' => ['required', 'string', 'max:90'],
            'items.*.caption' => ['nullable', 'string', 'max:80'],
            'items.*.note' => ['nullable', 'string', 'max:240'],
        ], ['items.*.room.required' => 'Choose a room for every photo.']);
        $done = $this->sorter->place($model, array_values($data['items']));

        $parts = [$done['placed'].' '.($done['placed'] === 1 ? 'photo' : 'photos').' put in their rooms'];
        if ($done['new_rooms'] !== []) {
            $parts[] = 'new '.(count($done['new_rooms']) === 1 ? 'room' : 'rooms').': '.implode(', ', $done['new_rooms']);
        }
        if ($done['removed'] > 0) {
            $parts[] = $done['removed'].' removed';
        }
        if ($done['full'] !== []) {
            $parts[] = implode(', ', $done['full']).' already '.(count($done['full']) === 1 ? 'has' : 'have').' 20 photos, so some wait below';
        }

        return back()->with('status', ucfirst(implode('; ', $parts)).'.');
    }

    private function card(Request $request, string $card): PropertyCard
    {
        abort_unless(PropertyCards::on(), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 404);

        return PropertyCards::ownedBy($user, $card);
    }

    /**
     * The photos waiting to be put in rooms, for the card page.
     *
     * @return list<array{id: string, thumb: string, room: string|null, caption: string|null, note: string|null, label: bool, appliance: string|null, sorted: bool, from: string|null}>
     */
    public static function waiting(string $cardId): array
    {
        $names = PropertyCardLink::query()->where('property_card_id', $cardId)->get()
            ->mapWithKeys(fn (PropertyCardLink $l) => [$l->id => $l->name.' ('.strtolower(PropertyCardLink::ROLES[$l->role] ?? $l->role).')']);

        return array_values(PropertyCardFile::query()->where('property_card_id', $cardId)->where('kind', PropertyCardFile::UNSORTED)->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (PropertyCardFile $f) => [
                'id' => $f->id, 'thumb' => route('seller.property-card.file', ['card' => $cardId, 'file' => $f->id, 'size' => 'thumb']),
                'room' => $f->suggested_room, 'caption' => $f->caption, 'note' => $f->note, 'label' => $f->shows_label, 'appliance' => $f->appliance,
                'sorted' => $f->sorted_at !== null,
                'from' => $f->added_by_link_id !== null ? ($names[$f->added_by_link_id] ?? 'a helper') : null, // Sprint 76.3
            ])->all());
    }
}
