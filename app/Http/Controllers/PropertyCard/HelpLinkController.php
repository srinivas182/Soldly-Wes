<?php

namespace App\Http\Controllers\PropertyCard;

use App\Domain\PropertyCard\CardHelpers;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardLink;
use App\Domain\PropertyCard\PropertyCards;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** The owner's helper links (Sprint 72.5): make one, end one, keep or remove what a helper added. */
class HelpLinkController extends Controller
{
    public function __construct(private readonly CardHelpers $helpers) {}

    public function store(Request $request, string $card): RedirectResponse
    {
        $card = $this->card($request, $card);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'role' => ['required', Rule::in(array_keys(PropertyCardLink::ROLES))],
            'rooms' => ['required', 'array', 'min:1', 'max:60'],
            'rooms.*' => ['integer'],
            'days' => ['required', Rule::in(PropertyCardLink::DAYS)],
        ], ['rooms.required' => 'Choose at least one room.']);
        abort_if($card->links()->whereNull('ended_at')->where('expires_at', '>', now())->count() >= 10, 422, 'Ten links are open already. End one first.');
        try {
            $this->helpers->make($card, $data['name'], $data['role'], array_values(array_map('intval', $data['rooms'])), (int) $data['days']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['rooms' => $e->getMessage()]);
        }

        return back()->with('status', 'The link is ready. Send it to '.$data['name'].'.');
    }

    public function end(Request $request, string $card, int $link): RedirectResponse
    {
        $card = $this->card($request, $card);
        $row = PropertyCardLink::query()->where('property_card_id', $card->id)->whereKey($link)->first();
        abort_if($row === null, 404);
        $this->helpers->end($row);

        return back()->with('status', 'The link has ended.');
    }

    /** "Send a new link" (Sprint 76.3): the old link ends, a new one for the same person and rooms works for 7 days. */
    public function renew(Request $request, string $card, int $link): RedirectResponse
    {
        $card = $this->card($request, $card);
        $row = PropertyCardLink::query()->where('property_card_id', $card->id)->whereKey($link)->first();
        abort_if($row === null, 404);
        $this->helpers->end($row);
        $this->helpers->make($card, $row->name, $row->role, $row->room_ids, 7);

        return back()->with('status', 'A new link is ready for '.$row->name.'. The old one no longer works.');
    }

    public function keep(Request $request, string $card): RedirectResponse
    {
        $card = $this->card($request, $card);
        $data = $this->choice($request);
        $this->helpers->keep($card, $data['type'], $data['id'], $data['field'] ?? null);

        return back()->with('status', 'Kept');
    }

    public function remove(Request $request, string $card): RedirectResponse
    {
        $card = $this->card($request, $card);
        $data = $this->choice($request);
        $this->helpers->remove($card, $data['type'], $data['id'], $data['field'] ?? null);

        return back()->with('status', 'Removed');
    }

    /** @return array{type: string, id: int|string, field?: string|null} */
    private function choice(Request $request): array
    {
        /** @var array{type: string, id: int|string, field?: string|null} */
        return $request->validate([
            'type' => ['required', Rule::in(['file', 'thing', 'field'])],
            'id' => ['required', 'string', 'max:26'],
            'field' => ['nullable', Rule::in(CardHelpers::FIELDS)],
        ]);
    }

    private function card(Request $request, string $card): PropertyCard
    {
        abort_unless(PropertyCards::on(), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 404);

        return PropertyCards::ownerOnly($user, $card);
    }
}
