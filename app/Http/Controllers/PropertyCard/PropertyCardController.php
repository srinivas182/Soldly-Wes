<?php

namespace App\Http\Controllers\PropertyCard;

use App\Domain\Agency\Models\Agency;
use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\Listing\Models\Listing;
use App\Domain\PropertyCard\AgentCards;
use App\Domain\PropertyCard\CardChoices;
use App\Domain\PropertyCard\CardFiles;
use App\Domain\PropertyCard\CardHelpers;
use App\Domain\PropertyCard\CardPdf;
use App\Domain\PropertyCard\CardToListing;
use App\Domain\PropertyCard\CardToSre;
use App\Domain\PropertyCard\Jobs\SendCardToSre;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardLink;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\PhotoSorter;
use App\Domain\PropertyCard\PropertyCards;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/** The seller's Property Cards (Sprint 72.1). Only the owner opens a card or a file; everyone else gets 404. */
class PropertyCardController extends Controller
{
    public function __construct(private readonly PropertyCards $cards, private readonly CardFiles $files) {}

    public static function routes(): void
    {
        $id = '[0-9a-z]{26}';
        Route::get('property-card', [self::class, 'index'])->name('property-card.index');
        Route::post('property-card', [self::class, 'store'])->middleware('throttle:20,1')->name('property-card.store');
        Route::post('property-card/{card}/answer', [self::class, 'answer'])->where('card', $id)->middleware('throttle:20,1')->name('property-card.answer'); // Sprint 72.8
    }

    /** One card's pages: outside the seller gate, so everyone but the owner gets 404. */
    public static function cardRoutes(): void
    {
        $id = '[0-9a-z]{26}';
        Route::get('property-card/{card}', [self::class, 'show'])->where('card', $id)->name('property-card.show');
        CardPhotosController::routes(); // Sprint 76.1: add all your photos, AI sorts them
        Route::patch('property-card/{card}', [self::class, 'update'])->where('card', $id)->middleware('throttle:120,1')->name('property-card.update');
        Route::delete('property-card/{card}', [self::class, 'destroy'])->where('card', $id)->name('property-card.destroy');
        Route::post('property-card/{card}/front', [self::class, 'front'])->where('card', $id)->middleware('throttle:30,1')->name('property-card.front');
        Route::get('property-card/{card}/files/{file}/{size}', [self::class, 'file'])->where(['card' => $id, 'file' => $id, 'size' => 'large|thumb|original'])->name('property-card.file');
        Route::post('property-card/{card}/rooms', [self::class, 'addRoom'])->where('card', $id)->middleware('throttle:60,1')->name('property-card.rooms.store');
        Route::patch('property-card/{card}/rooms/{room}', [self::class, 'renameRoom'])->where('card', $id)->whereNumber('room')->middleware('throttle:120,1')->name('property-card.rooms.update');
        Route::delete('property-card/{card}/rooms/{room}', [self::class, 'removeRoom'])->where('card', $id)->whereNumber('room')->name('property-card.rooms.destroy');
        Route::post('property-card/{card}/rooms/order', [self::class, 'orderRooms'])->where('card', $id)->middleware('throttle:60,1')->name('property-card.rooms.order');
        // Sprint 72.2: a room
        Route::get('property-card/{card}/rooms/{room}', [RoomController::class, 'show'])->where('card', $id)->whereNumber('room')->name('property-card.rooms.show');
        Route::put('property-card/{card}/rooms/{room}', [RoomController::class, 'update'])->where('card', $id)->whereNumber('room')->middleware('throttle:240,1')->name('property-card.rooms.save');
        Route::post('property-card/{card}/rooms/{room}/photos', [RoomController::class, 'photos'])->where('card', $id)->whereNumber('room')->middleware('throttle:60,1')->name('property-card.rooms.photos');
        Route::delete('property-card/{card}/rooms/{room}/photos/{file}', [RoomController::class, 'removePhoto'])->where(['card' => $id, 'file' => $id])->whereNumber('room')->name('property-card.rooms.photos.destroy');
        // Sprint 72.3: appliances
        Route::post('property-card/{card}/things', [ThingController::class, 'store'])->where('card', $id)->middleware('throttle:60,1')->name('property-card.things.store');
        Route::put('property-card/{card}/things/{thing}', [ThingController::class, 'update'])->where('card', $id)->whereNumber('thing')->middleware('throttle:120,1')->name('property-card.things.update');
        Route::delete('property-card/{card}/things/{thing}', [ThingController::class, 'destroy'])->where('card', $id)->whereNumber('thing')->name('property-card.things.destroy');
        Route::post('property-card/{card}/things/{thing}/receipt', [ThingController::class, 'receipt'])->where('card', $id)->whereNumber('thing')->middleware('throttle:30,1')->name('property-card.things.receipt');
        Route::delete('property-card/{card}/things/{thing}/receipt', [ThingController::class, 'removeReceipt'])->where('card', $id)->whereNumber('thing')->name('property-card.things.receipt.destroy');
        Route::post('property-card/{card}/things/{thing}/value', [ThingController::class, 'value'])->where('card', $id)->whereNumber('thing')->middleware('throttle:20,1')->name('property-card.things.value'); // Sprint 76.2
        // Sprint 72.5: helpers by link
        Route::post('property-card/{card}/links', [HelpLinkController::class, 'store'])->where('card', $id)->middleware('throttle:20,1')->name('property-card.links.store');
        Route::delete('property-card/{card}/links/{link}', [HelpLinkController::class, 'end'])->where('card', $id)->whereNumber('link')->name('property-card.links.end');
        Route::post('property-card/{card}/links/{link}/renew', [HelpLinkController::class, 'renew'])->where('card', $id)->whereNumber('link')->middleware('throttle:20,1')->name('property-card.links.renew'); // Sprint 76.3
        Route::post('property-card/{card}/helper/keep', [HelpLinkController::class, 'keep'])->where('card', $id)->middleware('throttle:120,1')->name('property-card.helper.keep');
        Route::post('property-card/{card}/helper/remove', [HelpLinkController::class, 'remove'])->where('card', $id)->middleware('throttle:120,1')->name('property-card.helper.remove');
        Route::post('property-card/{card}/to-listing', [self::class, 'toListing'])->where('card', $id)->middleware('throttle:10,1')->name('property-card.to-listing'); // Sprint 72.7
        Route::get('property-card/{card}/pdf', [self::class, 'pdf'])->where('card', $id)->middleware('throttle:20,1')->name('property-card.pdf'); // Sprint 72.6
        Route::post('property-card/{card}/label', [LabelController::class, 'read'])->where('card', $id)->middleware('throttle:10,1')->name('property-card.label'); // Sprint 72.4
        // Sprint 72.8: the agent sends the card they started; the owner changes or removes "Your agent".
        Route::post('property-card/{card}/send', [self::class, 'send'])->where('card', $id)->middleware('throttle:10,1')->name('property-card.send');
        Route::post('property-card/{card}/sre', [self::class, 'sre'])->where('card', $id)->middleware('throttle:5,1')->name('property-card.sre'); // Sprint 72.9
        Route::put('property-card/{card}/agent', [self::class, 'agent'])->where('card', $id)->middleware('throttle:10,1')->name('property-card.agent');
        Route::post('property-card/{card}/rooms/{room}/copy', [RoomController::class, 'copy'])->where('card', $id)->whereNumber('room')->middleware('throttle:30,1')->name('property-card.rooms.copy');
    }

    public function index(Request $request): \Inertia\Response
    {
        $user = $this->owner($request);
        $cards = PropertyCard::query()->where('owner_id', $user->id)->latest()->get();
        $used = $cards->pluck('listing_id')->filter()->all();
        $listings = Listing::acrossAgencies()->where('seller_id', $user->id)->whereNotIn('id', $used)->latest()->get()
            ->map(fn (Listing $l) => ['id' => $l->id, 'address' => trim(($l->unit_number ? $l->unit_number.'/' : '').$l->street_number.' '.$l->street_name).', '.$l->suburb_name])->values();

        return Inertia::render('areas/seller/property-card/index', [
            'cards' => $cards->map(fn (PropertyCard $c) => [
                'id' => $c->id,
                'address' => $c->shortAddress(),
                'front' => $c->front_file_id !== null ? $this->fileUrl($c, $c->front_file_id, 'thumb') : null,
                'rooms' => $c->rooms()->count(),
                'percent' => $this->cards->progress($c)['percent'],
            ])->values(),
            'listings' => $listings,
            // Sprint 72.8: cards an agent started at the appraisal, waiting for this owner's yes
            'waiting' => AgentCards::waitingFor($user)->map(fn (PropertyCard $c) => [
                'id' => $c->id, 'address' => $c->shortAddress(), 'agent' => $c->agent?->name, 'agency' => $c->agency_id !== null ? Agency::query()->whereKey($c->agency_id)->value('name') : null,
                'rooms' => $c->rooms()->count(), 'photos' => $c->files()->whereIn('kind', ['front', 'photo'])->count(),
                'until' => $c->sent_at?->copy()->addDays(AgentCards::ANSWER_DAYS)->timezone('Australia/Sydney')->format('j F Y'),
            ])->values(),
            'types' => ['residential' => CardChoices::HOME_TYPES, 'commercial' => CardChoices::COMMERCIAL_TYPES],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->owner($request);
        if ($request->filled('listing_id')) {
            $listing = Listing::acrossAgencies()->where('seller_id', $user->id)->whereKey((string) $request->input('listing_id'))->first();
            abort_if($listing === null, 404);
            $card = PropertyCard::query()->where('owner_id', $user->id)->where('listing_id', $listing->id)->first() ?? $this->cards->fromListing($user, $listing);
        } else {
            $card = $this->cards->start($user, $this->details($request, true));
        }

        return redirect()->route('seller.property-card.show', $card->id)->with('status', 'Your Property Card. Only you can open it.');
    }

    public function show(Request $request, string $card): \Inertia\Response
    {
        $user = $this->owner($request);
        $card = PropertyCards::ownedBy($user, $card);
        $held = $card->heldByAgent();
        $rooms = $card->rooms()->with('photos')->get();
        $progress = $this->cards->progress($card);

        return Inertia::render('areas/seller/property-card/show', [
            'card' => [
                'id' => $card->id,
                'address' => $card->address(),
                'short' => $card->shortAddress(),
                'category' => $card->category,
                'property_type' => $card->property_type,
                'type_label' => CardChoices::typeLabel($card->category, $card->property_type),
                'unit_number' => $card->unit_number, 'street_number' => $card->street_number, 'street_name' => $card->street_name,
                'suburb' => $card->suburb, 'state' => $card->state, 'postcode' => $card->postcode,
                'beds' => $card->beds, 'baths' => $card->baths, 'cars' => $card->cars, 'land_m2' => $card->land_m2, 'house_m2' => $card->house_m2,
                'front' => $card->front_file_id !== null ? $this->fileUrl($card, $card->front_file_id, 'large') : null,
                'photos' => $rooms->sum(fn (PropertyCardRoom $r) => $r->photos->count()) + ($card->front_file_id !== null ? 1 : 0),
                'from_listing' => $card->listing_id !== null,
                'features' => $card->features ?? [], 'hot_water' => $card->hot_water, 'power' => $card->power ?? [], 'plan' => $card->plan,
                'things' => $card->things()->count(),
            ],
            'rooms' => $rooms->map(fn (PropertyCardRoom $r) => [
                'id' => $r->id,
                'kind' => $r->kind,
                'name' => $r->name,
                'label' => $r->label(),
                'area' => $r->area(),
                'photo' => $r->photos->first() !== null ? $this->fileUrl($card, $r->photos->first()->id, 'thumb') : null,
                'missing' => PropertyCards::missing($r, $r->photos->count()),
                'from_helpers' => $r->photos->whereNotNull('added_by_link_id')->count() + count($r->helper_fields ?? []),
            ])->values(),
            'progress' => $progress,
            'roomKinds' => CardChoices::rooms($card->category),
            'links' => $card->links()->limit(20)->get()->map(fn (PropertyCardLink $l) => [
                'id' => $l->id, 'name' => $l->name, 'role' => PropertyCardLink::ROLES[$l->role] ?? $l->role,
                'rooms' => $rooms->whereIn('id', $l->room_ids)->map(fn (PropertyCardRoom $r) => $r->label())->values(),
                'until' => $l->expires_at->timezone('Australia/Sydney')->format('j M, g:i a'), 'opened' => $l->opened_at !== null, 'live' => $l->live(),
                'url' => $l->live() ? CardHelpers::url($l) : null,
            ])->values(),
            'helperRoles' => PropertyCardLink::ROLES,
            // Sprint 72.7: where the card can go, and the photos to choose from
            // Sprint 72.8: an agent working on it before the owner takes it; or the owner's "Your agent"
            'holder' => $held ? [
                'owner' => $card->invite_name, 'email' => $card->invite_email,
                'sent' => $card->sent_at?->timezone('Australia/Sydney')->format('j F'),
                'until' => $card->sent_at?->copy()->addDays(AgentCards::ANSWER_DAYS)->timezone('Australia/Sydney')->format('j F Y'),
                'area' => app(AreaResolver::class)->canUse($user, Area::Agent) ? 'agent' : 'agency',
                'back' => $card->pipeline_deal_id !== null ? (app(AreaResolver::class)->canUse($user, Area::Agent) ? '/agent' : '/agency').'/pipeline/'.$card->pipeline_deal_id : null,
            ] : null,
            'yourAgent' => ! $held && $card->agent_id !== null ? ['name' => $card->agent?->name, 'agency' => $card->agency_id !== null ? Agency::query()->whereKey($card->agency_id)->value('name') : null] : null,
            // Sprint 72.9: "Keep my card on SRE too", only with the switch on
            'sre' => ! $held && CardToSre::on() && CardToSre::takes($card) ? [
                'status' => $card->sre_status, 'problem' => $card->sre_problem, 'link' => CardToSre::link($card),
                'ends' => $card->sre_link_ends_at?->timezone('Australia/Sydney')->format('j F Y'), 'sent_photos' => $card->sre_photos,
                'photos' => count(app(CardToSre::class)->photos($card)), 'max' => CardToSre::MAX_PHOTOS, 'agreement' => CardToSre::AGREEMENT,
            ] : null,
            'drafts' => $held ? [] : CardToListing::drafts($user)->map(fn (Listing $l) => ['id' => $l->public_id, 'address' => $l->displayAddress()])->values(),
            'cardPhotos' => PropertyCardFile::query()->where('property_card_id', $card->id)->whereIn('kind', ['front', 'photo'])->whereNull('added_by_link_id')->orderBy('created_at')->limit(60)->get()
                ->map(fn (PropertyCardFile $f) => ['id' => $f->id, 'thumb' => $this->fileUrl($card, $f->id, 'thumb')])->values(),
            'helperDays' => PropertyCardLink::DAYS,
            // Sprint 76.1: photos waiting to be put in rooms, with the AI's suggestions
            'waiting' => $held ? [] : CardPhotosController::waiting($card->id),
            'sorter' => app(PhotoSorter::class)->available(),
            'home' => ['features' => CardChoices::features($card->category), 'featureGroups' => (array) config('listing.feature_groups') + ['commercial' => 'Commercial'],
                'hotWater' => CardChoices::HOT_WATER, 'power' => CardChoices::HOME_POWER, 'plans' => CardChoices::PLANS],
            'types' => ['residential' => CardChoices::HOME_TYPES, 'commercial' => CardChoices::COMMERCIAL_TYPES],
        ]);
    }

    public function update(Request $request, string $card): RedirectResponse
    {
        $card = PropertyCards::ownedBy($this->owner($request), $card);
        $card->update($this->details($request, false, $card->category));

        return back();
    }

    public function destroy(Request $request, string $card): RedirectResponse
    {
        $user = $this->owner($request);
        $card = PropertyCards::ownedBy($user, $card);
        $request->validate(['confirm' => ['required', 'accepted']]);
        $back = $card->heldByAgent() && $card->pipeline_deal_id !== null
            ? (app(AreaResolver::class)->canUse($user, Area::Agent) ? '/agent' : '/agency').'/pipeline/'.$card->pipeline_deal_id : null;
        $this->cards->remove($card, $user);

        return ($back !== null ? redirect($back) : redirect()->route('seller.property-card.index'))->with('status', 'The home and every photo on its card are deleted.');
    }

    public function front(Request $request, string $card): RedirectResponse
    {
        $card = PropertyCards::ownedBy($this->owner($request), $card);
        $request->validate(['photo' => ['required', 'file', 'image', 'max:20480']]);
        try {
            $file = $this->files->storePhoto($card, (string) file_get_contents($request->file('photo')->getRealPath()), 'front');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['photo' => $e->getMessage()]);
        }
        $old = $card->front_file_id !== null ? PropertyCardFile::query()->find($card->front_file_id) : null;
        $card->update(['front_file_id' => $file->id]);
        if ($old !== null) {
            $this->files->delete($old);
        }

        return back()->with('status', 'Saved');
    }

    public function file(Request $request, string $card, string $file, string $size): Response
    {
        $card = PropertyCards::ownedBy($this->owner($request), $card);
        $row = PropertyCardFile::query()->whereKey($file)->where('property_card_id', $card->id)->first();
        abort_if($row === null, 404);

        return response($this->files->read($row, $size), 200, [
            'Content-Type' => $row->mime ?? 'image/jpeg',
            'Content-Disposition' => ($row->mime ?? '') === 'application/pdf' ? 'inline; filename="receipt.pdf"' : 'inline',
            // Live test, 1 Jan 2027: never kept by the browser, so the next person on a shared computer can't see it.
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Sprint 72.8: the agent who started the card sends it to the owner (again, if the email was wrong). */
    public function send(Request $request, string $card, AgentCards $agents): RedirectResponse
    {
        $user = $this->owner($request);
        $card = PropertyCards::ownedBy($user, $card);
        abort_unless($card->heldByAgent() && $card->agent_id === $user->id, 404);
        $data = $request->validate(['email' => ['nullable', 'email:rfc', 'max:190']]);
        $agents->send($card, $user, $data['email'] ?? null);

        return back()->with('status', 'Sent to '.$card->invite_email.'. It becomes theirs when they say yes, and then you can no longer open it.');
    }

    /** Sprint 72.9: with the owner's yes (its time kept), the card and its photos go to SRE in the background. */
    public function sre(Request $request, string $card): RedirectResponse
    {
        $card = PropertyCards::ownerOnly($this->owner($request), $card);
        abort_unless(CardToSre::on() && CardToSre::takes($card), 404);
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Tick the box to say yes first.']);
        abort_if($card->sre_status === 'sending', 409, 'It is being sent already.');
        $card->forceFill(['sre_agreed_at' => now(), 'sre_status' => 'sending', 'sre_problem' => null])->save();
        SendCardToSre::dispatch($card->id);

        return back()->with('status', 'Sending your card and photos to Social Real Estate. The link shows here when the last photo is in.');
    }

    /** Sprint 72.8: the owner says whether it is their home. */
    public function answer(Request $request, string $card, AgentCards $agents): RedirectResponse
    {
        $user = $this->owner($request);
        $row = PropertyCard::query()->whereKey($card)->first();
        abort_if($row === null, 404);
        $yes = $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $agents->answer($row, $user, (bool) $yes);

        return $yes
            ? redirect()->route('seller.property-card.show', $row->id)->with('status', 'It is your Property Card now. Only you can open it.')
            : redirect()->route('seller.property-card.index')->with('status', 'Deleted, with every photo on it.');
    }

    /** Sprint 72.8: the owner changes "Your agent" (by email) or removes it (no email). The agent is not told. */
    public function agent(Request $request, string $card, AgentCards $agents): RedirectResponse
    {
        $user = $this->owner($request);
        $card = PropertyCards::ownerOnly($user, $card);
        $email = $request->validate(['email' => ['nullable', 'email:rfc', 'max:190']])['email'] ?? null;
        $agents->changeAgent($card, $user, $email);

        return back()->with('status', $email === null || $email === '' ? 'Removed. No agent shows on your card.' : 'Your agent is changed.');
    }

    /** Sprint 72.7: chosen photos, features, room sizes and what stays go into one of the owner's draft listings. */
    public function toListing(Request $request, string $card, CardToListing $move): RedirectResponse
    {
        $user = $this->owner($request);
        $card = PropertyCards::ownerOnly($user, $card);
        $data = $request->validate([
            'listing' => ['required', 'string', 'max:40'],
            'photos' => ['array', 'max:50'], 'photos.*' => ['string', 'size:26'],
            'features' => ['boolean'], 'sizes' => ['boolean'], 'stays' => ['boolean'],
        ]);
        $listing = CardToListing::drafts($user)->firstWhere('public_id', $data['listing']);
        abort_if($listing === null, 404);
        $done = $move->apply($card, $listing, $user, array_values($data['photos'] ?? []), (bool) ($data['features'] ?? false), (bool) ($data['sizes'] ?? false), (bool) ($data['stays'] ?? false));
        $parts = array_filter([
            $done['photos'] > 0 ? $done['photos'].' '.($done['photos'] === 1 ? 'photo' : 'photos') : null,
            $done['features'] > 0 ? $done['features'].' new '.($done['features'] === 1 ? 'feature' : 'features') : null,
            $done['sizes'] ? 'room sizes' : null,
            $done['stays'] ? 'what stays' : null,
        ]);

        return back()->with('status', ($parts === [] ? 'Nothing new to add.' : 'Added to your draft: '.implode(', ', $parts).'.').' Check it in the Listing Studio before you send it for approval.');
    }

    /** Sprint 72.6: the card as a PDF for an insurer, with or without prices and serial numbers. */
    public function pdf(Request $request, string $card, CardPdf $pdf): Response
    {
        $card = PropertyCards::ownerOnly($this->owner($request), $card);
        $private = $request->boolean('prices');
        $name = 'Property Card - '.preg_replace('/[^A-Za-z0-9 ]/', '', $card->shortAddress()).'.pdf';

        return response($pdf->render($card, $private), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function addRoom(Request $request, string $card): RedirectResponse
    {
        $card = PropertyCards::ownedBy($this->owner($request), $card);
        $data = $request->validate([
            'kind' => ['required', Rule::in(CardChoices::rooms($card->category))],
            'name' => ['nullable', 'string', 'max:60'],
        ]);
        abort_if($card->rooms()->count() >= 60, 422, 'A card holds 60 rooms at most.');
        PropertyCardRoom::query()->create([...$data, 'property_card_id' => $card->id, 'position' => (int) $card->rooms()->max('position') + 1]);

        return back()->with('status', 'Room added');
    }

    public function renameRoom(Request $request, string $card, int $room): RedirectResponse
    {
        $room = $this->room($request, $card, $room);
        $room->update($request->validate(['name' => ['nullable', 'string', 'max:60']]));

        return back();
    }

    public function removeRoom(Request $request, string $card, int $room): RedirectResponse
    {
        $room = $this->room($request, $card, $room);
        foreach (PropertyCardFile::query()->where('property_card_room_id', $room->id)->get() as $file) {
            $this->files->delete($file);
        }
        $room->delete();

        return back()->with('status', 'Room removed');
    }

    public function orderRooms(Request $request, string $card): RedirectResponse
    {
        $card = PropertyCards::ownedBy($this->owner($request), $card);
        $ids = $request->validate(['rooms' => ['required', 'array', 'max:60'], 'rooms.*' => ['integer']])['rooms'];
        foreach (array_values($ids) as $i => $id) {
            PropertyCardRoom::query()->where('property_card_id', $card->id)->whereKey($id)->update(['position' => $i]);
        }

        return back();
    }

    private function room(Request $request, string $card, int $room): PropertyCardRoom
    {
        $card = PropertyCards::ownedBy($this->owner($request), $card);
        $row = PropertyCardRoom::query()->where('property_card_id', $card->id)->whereKey($room)->first();
        abort_if($row === null, 404);

        return $row;
    }

    /** @return array<string, mixed> */
    private function details(Request $request, bool $new, ?string $category = null): array
    {
        $req = $new ? 'required' : 'sometimes';
        $category ??= (string) $request->input('category', 'residential') === 'commercial' ? 'commercial' : 'residential';

        return $request->validate([
            'category' => $new ? ['required', Rule::in(['residential', 'commercial'])] : ['prohibited'],
            'property_type' => [$req, Rule::in(array_keys(CardChoices::types($category)))],
            'unit_number' => ['nullable', 'string', 'max:20'],
            'street_number' => ['nullable', 'string', 'max:20'],
            'street_name' => [$req, 'string', 'max:120'],
            'suburb' => [$req, 'string', 'max:80'],
            'state' => [$req, Rule::in(['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])],
            'postcode' => [$req, 'regex:/^\d{4}$/'],
            'beds' => ['nullable', 'integer', 'min:0', 'max:20'],
            'baths' => ['nullable', 'integer', 'min:0', 'max:20'],
            'cars' => ['nullable', 'integer', 'min:0', 'max:20'],
            'land_m2' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'house_m2' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            // Sprint 72.3: the home
            'features' => ['nullable', 'array', 'max:80'],
            'features.*' => [Rule::in(array_keys(array_merge(...array_values(CardChoices::features($category)))))],
            'hot_water' => ['nullable', Rule::in(CardChoices::HOT_WATER)],
            'power' => ['nullable', 'array', 'max:5'],
            'power.*' => [Rule::in(CardChoices::HOME_POWER)],
            'plan' => ['nullable', Rule::in(array_keys(CardChoices::PLANS))],
        ], ['postcode.regex' => 'A postcode has four digits.']);
    }

    private function owner(Request $request): User
    {
        abort_unless(PropertyCards::on(), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 404);

        return $user;
    }

    private function fileUrl(PropertyCard $card, string $file, string $size): string
    {
        return route('seller.property-card.file', ['card' => $card->id, 'file' => $file, 'size' => $size]);
    }
}
