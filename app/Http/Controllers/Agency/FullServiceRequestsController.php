<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Marketplace\FullServiceMoves;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\FullServiceMove;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Private sellers asking the agency for full service (Sprint 10.5). */
class FullServiceRequestsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly FullServiceMoves $moves) {}

    public function index(): Response
    {
        $agencyId = (int) $this->current->id();

        return Inertia::render('areas/agency/full-service', [
            'requests' => FullServiceMove::query()->with(['seller', 'listing', 'agent'])->where('agency_id', $agencyId)->latest('id')->limit(50)->get()->map(fn (FullServiceMove $m) => [
                'id' => $m->id,
                'address' => $m->listing->displayAddress(),
                'seller' => $m->seller->name,
                'note' => $m->seller_note,
                'status' => $m->status,
                'commission' => $m->commission_percent,
                'marketing' => $m->marketing_cents !== null ? AgencyService::money($m->marketing_cents) : null,
                'agent' => $m->agent?->name,
                'referral_due' => $m->referral_due_cents !== null ? AgencyService::money($m->referral_due_cents) : null,
            ])->values(),
            'agents' => AgentProfile::acrossAgencies()->with('user')->where('agency_id', $agencyId)->whereNotNull('licence_number')->get()
                ->map(fn (AgentProfile $a) => ['id' => $a->user_id, 'name' => $a->user->name ?? 'Agent'])->values(),
            'referral_percent' => (int) config('marketplace.referral_bps', 2000) / 100,
        ]);
    }

    public function accept(Request $request, FullServiceMove $move): RedirectResponse
    {
        $agencyId = (int) $this->current->id();
        abort_unless($move->agency_id === $agencyId, 404);
        $agents = AgentProfile::acrossAgencies()->where('agency_id', $agencyId)->whereNotNull('licence_number')->pluck('user_id')->all();
        $data = $request->validate([
            'commission_percent' => ['required', 'numeric', 'min:0.1', 'max:10'],
            'marketing' => ['required', 'numeric', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:1000'],
            'agent_user_id' => ['nullable', 'integer', Rule::in($agents)],
        ]);
        $this->moves->accept($move, $this->user($request), (float) $data['commission_percent'], (int) round((float) $data['marketing'] * 100), $data['note'] ?? null, isset($data['agent_user_id']) ? (int) $data['agent_user_id'] : null);

        return back()->with('status', 'Sent to the seller to sign.');
    }

    public function decline(Request $request, FullServiceMove $move): RedirectResponse
    {
        abort_unless($move->agency_id === (int) $this->current->id(), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->moves->decline($move, $this->user($request), (string) $data['reason']);

        return back()->with('status', 'Declined. The seller has been told.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
