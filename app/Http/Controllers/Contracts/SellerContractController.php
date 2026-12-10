<?php

namespace App\Http\Controllers\Contracts;

use App\Domain\Compliance\Contracts\ContractBundles;
use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The seller's contract bundle page (Sprint 17.1): order it, give the title details, follow its progress. */
class SellerContractController extends Controller
{
    public function __construct(private readonly ContractBundles $contracts) {}

    public function show(Request $request, string $listing): Response
    {
        $model = $this->listing($request, $listing);
        $contract = $this->contracts->current($model);
        $bundle = $this->contracts->bundle($model);

        return Inertia::render('listing/contract', [
            'listing' => ['id' => $model->public_id, 'address' => $model->displayAddress(), 'state' => strtoupper((string) $model->state)],
            'bundle' => $bundle === null ? null : ['label' => $bundle['label'], 'price_cents' => $this->contracts->price($model)],
            'available' => $this->contracts->available($model),
            'partner' => $this->contracts->partner()['name'],
            'contract' => $contract === null ? null : [
                'status' => $contract->status,
                'label' => $contract->label(),
                'owners' => $contract->owners ?? [],
                'title_reference' => $contract->title_reference,
                'notes' => $contract->notes,
                'ordered_at' => $contract->ordered_at?->toIso8601String(),
                'started_at' => $contract->started_at?->toIso8601String(),
                'due_at' => $contract->due_at?->toIso8601String(),
                'ready_at' => $contract->ready_at?->toIso8601String(),
                'items' => array_map(fn (array $i) => ['label' => $i['label'], 'done' => $i['done']], $this->contracts->items($contract)),
            ],
        ]);
    }

    public function details(Request $request, string $listing): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $contract = $this->contracts->current($model);
        abort_if($contract === null || ! $contract->isOpen(), 404);
        $data = $request->validate([
            'owners' => ['required', 'array', 'min:1', 'max:6'],
            'owners.*' => ['nullable', 'string', 'max:120'],
            'title_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['owners.required' => 'Add at least one owner, as named on the title.']);
        /** @var array{owners: list<string>, title_reference?: string|null, notes?: string|null} $data */
        $first = $contract->status === 'needs_details';
        $this->contracts->details($contract, $data, $this->user($request));

        return back()->with('status', $first ? "Thanks. {$contract->partner_name} has your details and will start shortly." : 'Updated. The conveyancer has the new details.');
    }

    private function listing(Request $request, string $publicId): Listing
    {
        return Listing::acrossAgencies()->where('public_id', $publicId)->where('seller_id', $this->user($request)->id)->firstOrFail();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
