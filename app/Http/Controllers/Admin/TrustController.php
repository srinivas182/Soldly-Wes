<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Buyer\Models\BriefReply;
use App\Domain\Buyer\Models\BuyerBrief;
use App\Domain\Shared\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trust and safety (Sprint 9.5): reported briefs and replies, and buyer's agents waiting for their
 * licence to be checked on the state register before their briefs go live.
 */
class TrustController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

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

        return Inertia::render('admin/trust', [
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
        ]);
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
