<?php

namespace App\Http\Controllers\PropertyCard;

use App\Domain\PropertyCard\CardChoices;
use App\Domain\PropertyCard\CardFiles;
use App\Domain\PropertyCard\CardHelpers;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardLink;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Domain\PropertyCard\PhotoSorter;
use App\Domain\PropertyCard\PropertyCards;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The helper's page (Sprint 72.5): no account, only the chosen rooms, and nothing private of the owner's. Search
 * engines stay out.
 */
class HelperController extends Controller
{
    public function __construct(private readonly CardHelpers $helpers, private readonly CardFiles $files) {}

    public static function routes(): void
    {
        $t = '[A-Za-z0-9]{40}';
        Route::get('card-help/{token}', [self::class, 'show'])->where('token', $t)->middleware('throttle:60,1')->name('card-help.show');
        // Sprint 76.3: all the photos at once (also the address a photography platform can send to)
        Route::post('card-help/{token}/photos/bulk', [self::class, 'bulk'])->where('token', $t)->middleware('throttle:30,1')->name('card-help.photos.bulk');
        Route::post('card-help/{token}/rooms/{room}/photos', [self::class, 'photos'])->where('token', $t)->whereNumber('room')->middleware('throttle:30,1')->name('card-help.photos');
        Route::put('card-help/{token}/rooms/{room}', [self::class, 'fill'])->where('token', $t)->whereNumber('room')->middleware('throttle:120,1')->name('card-help.fill');
        Route::post('card-help/{token}/rooms/{room}/things', [self::class, 'thing'])->where('token', $t)->whereNumber('room')->middleware('throttle:30,1')->name('card-help.things');
        Route::get('card-help/{token}/files/{file}', [self::class, 'file'])->where(['token' => $t, 'file' => '[0-9a-z]{26}'])->middleware('throttle:240,1')->name('card-help.file');
    }

    public function show(string $token): Response
    {
        abort_unless(PropertyCards::on(), 404);
        $link = CardHelpers::find($token);
        if ($link === null || ! $link->live()) {
            return self::headers(Inertia::render('property-card/help-ended', ['ended' => $link !== null])->toResponse(request())->setStatusCode($link === null ? 404 : 410));
        }
        if ($link->opened_at === null) {
            $link->update(['opened_at' => now()]);
        }
        $card = self::card($link);
        $rooms = PropertyCardRoom::query()->where('property_card_id', $card->id)->whereIn('id', $link->room_ids)->orderBy('position')->get();

        return self::headers(Inertia::render('property-card/help', [
            'link' => ['name' => $link->name, 'until' => $link->expires_at->timezone('Australia/Sydney')->format('j M, g:i a'), 'token' => $token],
            'address' => $card->address(),
            'rooms' => $rooms->map(fn (PropertyCardRoom $r) => [
                'id' => $r->id, 'label' => $r->label(),
                'long_m' => $r->long_m, 'wide_m' => $r->wide_m, 'ceiling_m' => $r->ceiling_m, 'area_m2' => $r->area_m2, 'area' => $r->area(),
                'floor' => $r->floor, 'walls' => $r->walls, 'bench' => $r->bench, 'has_bench' => in_array($r->kind, CardChoices::WITH_BENCH, true),
                'mine' => array_keys(array_filter($r->helper_fields ?? [], fn ($id) => $id === $link->id)),
                'photos' => PropertyCardFile::query()->where('property_card_room_id', $r->id)->where('added_by_link_id', $link->id)->get()
                    ->map(fn (PropertyCardFile $f) => route('card-help.file', ['token' => $token, 'file' => $f->id]))->values(),
                'things' => PropertyCardThing::query()->where('property_card_room_id', $r->id)->where('added_by_link_id', $link->id)->get()
                    ->map(fn (PropertyCardThing $t) => ['name' => $t->name, 'brand' => $t->brand, 'model' => $t->model])->values(),
            ])->values(),
            'choices' => ['floors' => CardChoices::FLOORS, 'walls' => CardChoices::WALLS, 'benches' => CardChoices::BENCHES, 'things' => CardChoices::THINGS, 'powerSources' => CardChoices::POWER_SOURCES],
        ])->toResponse(request()));
    }

    /**
     * All the photos at once (Sprint 76.3, minutes of 2 Jan 2027): 8 at a time, sorted by AI, waiting for the owner to
     * check where they go. A photography platform can send to the same address (multipart "photos[]"), as long as the
     * link is live.
     */
    public function bulk(Request $request, string $token, PhotoSorter $sorter): RedirectResponse|JsonResponse
    {
        $link = self::link($token);
        $request->validate([
            'photos' => ['required', 'array', 'max:'.PhotoSorter::BATCH],
            'photos.*' => ['file', 'image', 'max:20480'],
        ], ['photos.max' => 'Send up to '.PhotoSorter::BATCH.' photos at a time.', 'photos.*.image' => 'Only photos can be sent here.']);
        $bytes = array_values(array_map(fn ($f) => (string) file_get_contents($f->getRealPath()), $request->file('photos')));
        $stored = $sorter->add(self::card($link), $bytes, $link->id);
        if ($request->expectsJson()) {
            return response()->json(['received' => count($stored), 'until' => $link->expires_at->toIso8601String()]);
        }

        return back()->with('status', 'Thank you. Your photos are with the owner.');
    }

    public function photos(Request $request, string $token, int $room): RedirectResponse
    {
        $link = self::link($token);
        $room = CardHelpers::room($link, $room);
        $request->validate(['photos' => ['required', 'array', 'max:10'], 'photos.*' => ['file', 'image', 'max:20480']]);
        if ($room->photos()->count() + count($request->file('photos')) > CardChoices::MAX_ROOM_PHOTOS) {
            throw ValidationException::withMessages(['photos' => 'This room has all the photos it can take.']);
        }
        foreach ($request->file('photos') as $photo) {
            try {
                $file = $this->files->storePhoto(self::card($link), (string) file_get_contents($photo->getRealPath()), 'photo', $room);
                $file->update(['added_by_link_id' => $link->id]);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['photos' => $e->getMessage()]);
            }
        }

        return back()->with('status', 'Thank you. Your photos are saved.');
    }

    public function fill(Request $request, string $token, int $room): RedirectResponse
    {
        $link = self::link($token);
        $room = CardHelpers::room($link, $room);
        $surface = ['nullable', 'string', 'max:60'];
        $data = $request->validate([
            'long_m' => ['nullable', 'numeric', 'min:0.3', 'max:100'], 'wide_m' => ['nullable', 'numeric', 'min:0.3', 'max:100'],
            'ceiling_m' => ['nullable', 'numeric', 'min:1.5', 'max:12'], 'area_m2' => ['nullable', 'numeric', 'min:0.5', 'max:5000'],
            'floor' => $surface, 'walls' => $surface, 'bench' => $surface,
        ]);
        $this->helpers->fill($link, $room, $data);

        return back();
    }

    public function thing(Request $request, string $token, int $room): RedirectResponse
    {
        $link = self::link($token);
        $room = CardHelpers::room($link, $room);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'brand' => ['nullable', 'string', 'max:80'], 'model' => ['nullable', 'string', 'max:80'],
            'power' => ['nullable', Rule::in(CardChoices::POWER_SOURCES)],
        ]);
        abort_if(PropertyCardThing::query()->where('added_by_link_id', $link->id)->count() >= 50, 422);
        PropertyCardThing::query()->create([...$data, 'property_card_id' => $link->property_card_id, 'property_card_room_id' => $room->id, 'added_by_link_id' => $link->id]);

        return back()->with('status', 'Saved');
    }

    /** Only a photo this helper added, through this link. */
    public function file(string $token, string $file): Response
    {
        $link = self::link($token);
        $row = PropertyCardFile::query()->whereKey($file)->where('added_by_link_id', $link->id)->first();
        abort_if($row === null, 404);

        return response($this->files->read($row, 'thumb'), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store, max-age=0'] + self::HEADERS);
    }

    private const HEADERS = ['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer'];

    private static function link(string $token): PropertyCardLink
    {
        abort_unless(PropertyCards::on(), 404);
        $link = CardHelpers::find($token);
        abort_if($link === null || ! $link->live(), 404);

        return $link;
    }

    private static function card(PropertyCardLink $link): PropertyCard
    {
        return PropertyCard::query()->findOrFail($link->property_card_id);
    }

    private static function headers(Response $response): Response
    {
        $response->headers->add(self::HEADERS);

        return $response;
    }
}
