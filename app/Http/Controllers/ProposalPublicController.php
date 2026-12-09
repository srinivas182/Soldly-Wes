<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Brand\BrandKits;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Proposals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** The owner's proposal, from a private link: read it, ask a question, accept it (Sprint 11.3). */
class ProposalPublicController extends Controller
{
    public function __construct(private readonly Proposals $proposals) {}

    public function show(string $token): Response
    {
        $p = $this->find($token);
        $p->load(['agency.storefront', 'agent', 'deal']);
        $profile = AgentProfile::acrossAgencies()->where('agency_id', $p->agency_id)->where('user_id', $p->agent_id)->first();
        $brand = app(BrandKits::class)->resolve($p->agency, $p->deal->office_id);

        return Inertia::render('proposal/show', [
            'token' => $token,
            'proposal' => [
                'status' => $p->status, 'address' => $p->deal->address, 'owner' => $p->deal->name, 'intro' => $p->intro, 'about' => $p->about,
                'method' => Proposal::METHODS[$p->method_of_sale] ?? $p->method_of_sale, 'price_low' => $p->price_low, 'price_high' => $p->price_high,
                'comparables' => $p->comparables ?? [], 'marketing' => $p->marketing ?? [], 'marketing_total' => $p->marketingTotal(),
                'commission_percent' => $p->commission_percent, 'commission' => $p->commissionCents(), 'fees_note' => $p->fees_note, 'demand' => $p->demand, 'reviews' => $p->reviews ?? [],
                'agency' => ['name' => $brand->name, 'logo' => $brand->logoUrl(), 'colour' => $brand->colour(),
                    'licence' => trim("{$p->agency->licence_state} {$p->agency->licence_number}"), 'brand' => $brand->toArray()],
                'agent' => ['name' => $p->agent->name, 'email' => $p->agent->email, 'phone' => $profile->phone ?? $p->agent->phone, 'photo' => $profile !== null && $profile->photo_path !== null ? Storage::disk('public')->url($profile->photo_path) : null, 'bio' => $profile?->bio],
                'accepted' => $p->accepted_at !== null,
            ],
            'sections' => Proposal::SECTIONS,
        ]);
    }

    /** Sent by the page as the owner reads: which section and for how long. */
    public function view(Request $request, string $token): HttpResponse
    {
        $p = $this->find($token);
        $data = $request->validate(['section' => ['required', 'string', 'max:30'], 'seconds' => ['nullable', 'integer', 'min:0'], 'device' => ['nullable', 'in:phone,tablet,computer']]);
        $this->proposals->viewed($p, (string) $data['section'], (int) ($data['seconds'] ?? 0), (string) ($data['device'] ?? 'computer'));

        return response()->noContent();
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'agree' => ['accepted']], ['agree.accepted' => 'Tick the box to go ahead.']);
        $this->proposals->accept($this->find($token), (string) $data['name']);

        return back()->with('status', 'proposal-accepted');
    }

    public function question(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:2000']]);
        $this->proposals->question($this->find($token), (string) $data['question']);

        return back()->with('status', 'proposal-question');
    }

    public function pdf(string $token): HttpResponse
    {
        return response($this->proposals->pdf($this->find($token)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="proposal.pdf"']);
    }

    private function find(string $token): Proposal
    {
        return Proposal::query()->where('token_hash', hash('sha256', $token))->whereIn('status', ['sent', 'accepted'])->firstOrFail();
    }
}
