<?php

namespace App\Http\Controllers\PropertyCard;

use App\Domain\PropertyCard\ApplianceValuer;
use App\Domain\PropertyCard\CardChoices;
use App\Domain\PropertyCard\CardFiles;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Domain\PropertyCard\PropertyCards;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Appliances of a Property Card (Sprint 72.3). Price and serial are encrypted; only the owner reaches them. */
class ThingController extends Controller
{
    public function __construct(private readonly CardFiles $files) {}

    public function store(Request $request, string $card): RedirectResponse
    {
        $card = $this->card($request, $card);
        abort_if($card->things()->count() >= CardChoices::MAX_THINGS, 422, 'A card holds '.CardChoices::MAX_THINGS.' appliances at most.');
        PropertyCardThing::query()->create([...$this->validated($request, $card), 'property_card_id' => $card->id]);

        return back()->with('status', 'Saved');
    }

    public function update(Request $request, string $card, int $thing): RedirectResponse
    {
        $card = $this->card($request, $card);
        $this->thing($card, $thing)->update($this->validated($request, $card, true));

        return back()->with('status', 'Saved');
    }

    public function destroy(Request $request, string $card, int $thing): RedirectResponse
    {
        $card = $this->card($request, $card);
        $row = $this->thing($card, $thing);
        $this->dropReceipt($row);
        $row->delete();

        return back()->with('status', 'Appliance removed');
    }

    public function receipt(Request $request, string $card, int $thing): RedirectResponse
    {
        $card = $this->card($request, $card);
        $row = $this->thing($card, $thing);
        $request->validate(['receipt' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,heic', 'max:20480']]);
        try {
            $file = $this->files->storeDocument($card, (string) file_get_contents($request->file('receipt')->getRealPath()), 'receipt');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['receipt' => $e->getMessage()]);
        }
        $this->dropReceipt($row);
        $row->update(['receipt_file_id' => $file->id]);

        return back()->with('status', 'Receipt saved');
    }

    public function removeReceipt(Request $request, string $card, int $thing): RedirectResponse
    {
        $row = $this->thing($this->card($request, $card), $thing);
        $this->dropReceipt($row);
        $row->update(['receipt_file_id' => null]);

        return back()->with('status', 'Receipt removed');
    }

    private function dropReceipt(PropertyCardThing $thing): void
    {
        $old = $thing->receipt_file_id !== null ? PropertyCardFile::query()->find($thing->receipt_file_id) : null;
        if ($old !== null) {
            $this->files->delete($old);
        }
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, PropertyCard $card, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';
        $data = $request->validate([
            'room_id' => ['nullable', 'integer'],
            'name' => [$req, 'string', 'max:80'],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'power' => ['nullable', Rule::in(CardChoices::POWER_SOURCES)],
            'price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'bought_on' => ['nullable', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')],
            'warranty_until' => ['nullable', 'date'],
            'serial' => ['nullable', 'string', 'max:60'],
            'stays' => ['sometimes', 'boolean'],
            'pin_file_id' => ['nullable', 'string', 'size:26'],
            'pin_x' => ['nullable', 'numeric', 'between:0,1', 'required_with:pin_file_id'],
            'pin_y' => ['nullable', 'numeric', 'between:0,1', 'required_with:pin_file_id'],
        ], ['bought_on.before_or_equal' => 'The month bought can\'t be in the future.']);
        if (array_key_exists('room_id', $data)) {
            $room = $data['room_id'] !== null ? PropertyCardRoom::query()->where('property_card_id', $card->id)->whereKey($data['room_id'])->first() : null;
            abort_if($data['room_id'] !== null && $room === null, 404);
            $data['property_card_room_id'] = $room?->id;
            unset($data['room_id']);
        }
        if (($data['pin_file_id'] ?? null) !== null) {
            $photo = PropertyCardFile::query()->whereKey($data['pin_file_id'])->where('property_card_id', $card->id)->where('kind', 'photo')->exists();
            abort_unless($photo, 404);
        }
        if (array_key_exists('bought_on', $data)) {
            $data['bought_on'] = $data['bought_on'] !== null ? Carbon::createFromFormat('Y-m-d', $data['bought_on'].'-01') : null;
        }
        if (array_key_exists('price', $data) && $data['price'] !== null) {
            $data['price'] = (string) round((float) $data['price'], 2);
        }
        foreach (['brand', 'model', 'serial'] as $k) {
            if (array_key_exists($k, $data) && is_string($data[$k])) {
                $data[$k] = trim($data[$k]) === '' ? null : trim($data[$k]);
            }
        }

        return $data;
    }

    private function card(Request $request, string $card): PropertyCard
    {
        abort_unless(PropertyCards::on(), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 404);

        return PropertyCards::ownedBy($user, $card);
    }

    private function thing(PropertyCard $card, int $thing): PropertyCardThing
    {
        $row = PropertyCardThing::query()->where('property_card_id', $card->id)->whereKey($thing)->first();
        abort_if($row === null, 404);

        return $row;
    }

    /** "What is it worth today?" (Sprint 76.2): AI estimates from the photo, condition and year bought. */
    public function value(Request $request, string $card, int $thing, ApplianceValuer $valuer): RedirectResponse|JsonResponse
    {
        $card = $this->card($request, $card);
        $row = $this->thing($card, $thing);
        $data = $request->validate([
            'condition' => ['required', Rule::in(ApplianceValuer::CONDITIONS)],
            'photo' => ['nullable', 'file', 'image', 'max:20480'],
        ], ['condition.required' => 'Choose its condition first.']);
        $photo = $request->file('photo');
        $valuer->estimate($card, $row, $data['condition'], $photo !== null ? (string) file_get_contents($photo->getRealPath()) : null);
        if ($request->expectsJson()) { // the appliance window shows the estimate without closing
            return response()->json(['thing' => self::payload($row->refresh(), $card->id)]);
        }

        return back()->with('status', 'Value estimated');
    }

    /**
     * What the pages show of one appliance; the serial only to say it is saved, never in a list.
     *
     * @return array<string, mixed>
     */
    public static function payload(PropertyCardThing $t, string $cardId): array
    {
        return [
            'id' => $t->id, 'room_id' => $t->property_card_room_id, 'name' => $t->name, 'brand' => $t->brand, 'model' => $t->model, 'power' => $t->power,
            'price' => $t->price !== null ? (float) $t->price : null, 'bought_on' => $t->bought_on?->format('Y-m'), 'warranty_until' => $t->warranty_until?->toDateString(),
            'serial' => $t->serial, 'stays' => $t->stays, 'pin_file_id' => $t->pin_file_id, 'pin_x' => $t->pin_x, 'pin_y' => $t->pin_y,
            'receipt' => $t->receipt_file_id !== null ? route('seller.property-card.file', ['card' => $cardId, 'file' => $t->receipt_file_id, 'size' => 'original']) : null,
            // Sprint 76.2: the estimate of today's value, and the photo it used
            'condition' => $t->condition,
            'value' => $t->valued_at === null ? null : [
                'low' => (int) $t->value_low, 'high' => (int) $t->value_high, 'reason' => $t->value_reason,
                'at' => $t->valued_at->copy()->setTimezone('Australia/Sydney')->format('j M Y'),
            ],
            'photo' => $t->photo_file_id !== null ? route('seller.property-card.file', ['card' => $cardId, 'file' => $t->photo_file_id, 'size' => 'thumb']) : null,
        ];
    }
}
