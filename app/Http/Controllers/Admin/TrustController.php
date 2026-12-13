<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Buyer\Models\BriefReply;
use App\Domain\Buyer\Models\BuyerBrief;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\HelpWork;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Trust\Models\TrustReport;
use App\Domain\Trust\TrustReports;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trust and safety (Sprint 9.5): reported briefs and replies, and buyer's agents waiting for their
 * licence to be checked on the state register before their briefs go live.
 */
class TrustController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** The trust team decides: dismiss, warn, suspend or remove (Sprint 17.6). */
    public function decide(Request $request, TrustReport $report, TrustReports $reports): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validate(['action' => ['required', Rule::in(TrustReports::ACTIONS)], 'note' => ['nullable', 'string', 'max:2000'], 'listing' => ['nullable', 'integer']]);
        $reports->decide($report, (string) $data['action'], $data['note'] ?? null, $user, isset($data['listing']) ? (int) $data['listing'] : null);

        return back()->with('status', match ($data['action']) {
            'dismiss' => 'Dismissed.', 'warn' => 'Warning sent.', 'suspend' => 'Paused, and they have been told why.', default => 'Removed, and they have been told why.'
        });
    }

    /** Not a duplicate after all (for example a unit and the whole building): closed, and not raised again for the same listings. */
    public function dismissDuplicate(Request $request, TrustReport $report): RedirectResponse
    {
        abort_unless($report->kind === 'duplicate_listing' && $report->status === 'open', 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $report->forceFill(['status' => 'dismissed', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $request->string('note')->limit(500)->toString() ?: null])->save();
        $this->audit->log('trust.duplicate_dismissed', $report->listing, [], ['report' => $report->id], $user);

        return back()->with('status', 'Marked as not a duplicate.');
    }

    /**
     * The listings in a duplicate report, each with its internal key so the team can act on one of them.
     *
     * @return list<array<string, mixed>>
     */
    private function duplicateListings(TrustReport $report): array
    {
        /** @var list<array<string, mixed>> $listings */
        $listings = array_values((array) ($report->evidence['listings'] ?? []));
        $keys = Listing::acrossAgencies()->whereIn('id', (array) ($report->evidence['listing_ids'] ?? []))->pluck('id', 'public_id');

        return array_map(fn (array $l) => [...$l, 'key' => $keys[(string) ($l['id'] ?? '')] ?? null], $listings);
    }

    public function index(): Response
    {
        $brief = fn (BuyerBrief $b) => [
            'id' => $b->id,
            'summary' => $b->summary(),
            'note' => $b->note,
            'status' => $b->status,
            'reports' => $b->reports,
            'poster' => $b->user->email,
            'licence' => $b->posted_as === 'agent' ? trim("{$b->agent_licence_state} {$b->agent_licence}") : null,
        ];

        $review = fn (SaleReview $r) => [...$r->toPublicArray(), 'agency' => $r->agency->name ?? Brand::name(), 'address' => $r->listing?->displayAddress(),
            'report_reason' => $r->report_reason, 'soldly' => $r->agency_id === null];

        return Inertia::render('admin/trust', [
            // The trust queue (Sprint 17.5 and 17.6): duplicates and reports, with the evidence.
            'duplicates' => TrustReport::query()->where('kind', 'duplicate_listing')->where('status', 'open')->oldest('id')->limit(50)->get()->map(fn (TrustReport $r) => [
                'id' => $r->id, 'address' => $r->evidence['address'] ?? null, 'details' => $r->details, 'listings' => $this->duplicateListings($r), 'at' => $r->created_at->toIso8601String(),
            ])->values(),
            'reports' => TrustReport::query()->with('listing')->where('kind', '!=', 'duplicate_listing')->where('status', 'open')->oldest('id')->limit(100)->get()->map(fn (TrustReport $r) => [
                'id' => $r->id, 'kind' => $r->kind, 'subject' => $r->subject_type, 'reason' => TrustReports::REASONS[$r->reason ?? ''] ?? $r->reason, 'details' => $r->details,
                'evidence' => $r->evidence ?? [], 'reporter' => $r->reporter_email, 'listing' => $r->listing?->public_id, 'at' => $r->created_at->toIso8601String(),
            ])->values(),
            // Verified sale reviews (Sprint 17.2): reported ones to decide, and SoldSolo's own to reply to.
            'sale_reviews' => [
                'reported' => SaleReview::query()->with(['listing', 'agency'])->where('status', 'live')->whereNotNull('reported_at')->oldest('reported_at')->get()->map($review)->values(),
                'soldly' => SaleReview::query()->with('listing')->where('status', 'live')->whereNull('agency_id')->whereNull('reply')->latest('submitted_at')->limit(20)->get()->map($review)->values(),
            ],
            'licences' => BuyerBrief::query()->where('posted_as', 'agent')->whereNull('licence_verified_at')->whereIn('status', ['live', 'paused'])->with(['user', 'suburbs'])->oldest('id')->get()->map($brief)->values(),
            'briefs' => BuyerBrief::query()->where('reports', '>', 0)->with(['user', 'suburbs'])->latest('updated_at')->limit(50)->get()->map($brief)->values(),
            'replies' => BriefReply::query()->where('status', 'reported')->with(['sender', 'brief.suburbs'])->latest('updated_at')->limit(50)->get()->map(fn (BriefReply $r) => [
                'id' => $r->id,
                'kind' => $r->kind,
                'text' => $r->text,
                'reason' => $r->report_reason,
                'sender' => $r->sender->email,
                'brief' => $r->brief->summary(),
            ])->values(),
            // Get Help jobs a seller raised a problem with (Sprint 10.3): nothing is charged until settled here.
            'disputes' => HelpTask::query()->where('status', 'disputed')->with(['seller', 'agency'])->oldest('disputed_at')->get()->map(fn (HelpTask $t) => [
                'id' => $t->id,
                'label' => $t->label(),
                'address' => $t->address,
                'seller' => $t->seller->email,
                'agency' => $t->agency?->name,
                'price' => AgencyService::money($t->price_cents),
                'price_cents' => $t->price_cents,
                'paid_by_soldly' => $t->assisted,
                'reason' => $t->dispute_reason,
                'done_note' => $t->done_note,
                'proof' => $t->proof,
                'messages' => $t->messages()->count(),
            ])->values(),
        ]);
    }

    public function resolveHelp(Request $request, HelpTask $task, HelpWork $work): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'in:charge,part,cancel'],
            'amount' => ['required_if:outcome,part', 'nullable', 'numeric', 'min:0'],
            'note' => ['required', 'string', 'max:1000'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $work->resolve($task, $user, (string) $data['outcome'], isset($data['amount']) ? (int) round((float) $data['amount'] * 100) : null, (string) $data['note']);

        return back()->with('status', 'Settled. The seller and the agency have been told.');
    }

    public function verifyLicence(Request $request, BuyerBrief $brief): RedirectResponse
    {
        $brief->forceFill(['licence_verified_at' => now(), 'licence_verified_by' => $request->user()?->getAuthIdentifier()])->save();
        $this->audit->log('buyer_briefs.licence_verified', $brief, [], ['licence' => $brief->agent_licence, 'state' => $brief->agent_licence_state]);

        return back()->with('status', 'Licence checked. The brief is live.');
    }

    public function brief(Request $request, BuyerBrief $brief): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:remove,restore']]);
        $brief->forceFill($data['action'] === 'remove' ? ['status' => 'removed'] : ['status' => 'live', 'reports' => 0])->save();
        $this->audit->log('buyer_briefs.'.$data['action'].'d', $brief);

        return back()->with('status', $data['action'] === 'remove' ? 'Brief removed.' : 'Brief restored.');
    }

    public function reply(Request $request, BriefReply $reply): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:remove,dismiss']]);
        $reply->forceFill(['status' => $data['action'] === 'remove' ? 'removed' : 'declined'])->save();
        $this->audit->log('buyer_briefs.reply_'.$data['action'], $reply->brief, [], ['reply' => $reply->id]);

        return back()->with('status', $data['action'] === 'remove' ? 'Reply removed.' : 'Report dismissed.');
    }
}
