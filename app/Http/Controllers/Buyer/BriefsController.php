<?php

namespace App\Http\Controllers\Buyer;

use App\Domain\Buyer\Briefs;
use App\Domain\Buyer\BuyerProfiles;
use App\Domain\Buyer\Models\BriefReply;
use App\Domain\Buyer\Models\BuyerBrief;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Valuation\PropertyType;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The buyer's briefs: say what you want, see the homes sellers and agencies answer with, and
 * choose whether to share your details.
 */
class BriefsController extends Controller
{
    public function __construct(private readonly Briefs $briefs, private readonly PublicListings $listings) {}

    public function index(Request $request, BuyerProfiles $profiles): Response
    {
        $user = $this->user($request);
        $mine = BuyerBrief::query()->where('user_id', $user->id)->whereNot('status', 'removed')->with(['suburbs', 'replies.listing'])->latest('id')->get();
        // Opening the page counts as seeing the replies.
        BriefReply::query()->whereIn('buyer_brief_id', $mine->pluck('id'))->where('status', 'sent')->update(['status' => 'seen', 'seen_at' => now()]);

        return Inertia::render('areas/buyer/briefs', [
            'briefs' => $mine->map(fn (BuyerBrief $b) => [
                'id' => $b->id,
                'summary' => $b->summary(),
                'status' => $b->status,
                'waiting_for_licence' => $b->posted_as === 'agent' && $b->licence_verified_at === null,
                'expires' => $b->expires_at->setTimezone('Australia/Sydney')->format('j M Y'),
                'form' => [
                    'suburbs' => $b->suburbs->map(fn (Suburb $s) => ['id' => $s->id, 'label' => $s->label()])->values(),
                    'property_types' => $b->property_types ?? [],
                    'min_bedrooms' => $b->min_bedrooms,
                    'max_price' => $b->max_price,
                    'features' => $b->features ?? [],
                    'finance' => $b->finance,
                    'timing' => $b->timing,
                    'note' => (string) $b->note,
                    'posted_as' => $b->posted_as,
                    'agent_licence' => (string) $b->agent_licence,
                    'agent_licence_state' => (string) $b->agent_licence_state,
                ],
                'replies' => $b->replies->whereNotIn('status', ['removed'])->sortByDesc('id')->map(fn (BriefReply $r) => [
                    'id' => $r->id,
                    'kind' => $r->kind,
                    'from' => $r->agency_id !== null ? 'A local agency' : 'A seller',
                    'text' => $r->text,
                    'status' => $r->status === 'sent' ? 'seen' : $r->status,
                    'home' => $r->listing === null ? null : [
                        'address' => $r->kind === 'preview' ? "{$r->listing->suburb_name} {$r->listing->state}" : $r->listing->displayAddress(),
                        'price' => $this->listings->price($r->listing),
                        'type' => $this->listings->typeLabel($r->listing),
                        'beds' => $r->listing->bedrooms,
                        'url' => $r->kind === 'listing' ? $this->listings->absoluteUrl($r->listing) : null,
                    ],
                ])->values(),
            ])->values(),
            'can_post' => $profiles->for($user)->verifiedMobile() !== null,
            'has_finance_badge' => $profiles->badges($user)['finance'] !== null,
            'options' => [
                'types' => array_map(fn (PropertyType $t) => ['value' => $t->value, 'label' => $t->label()], PropertyType::cases()),
                'finance' => collect(BuyerBrief::FINANCE)->map(fn ($label, $value) => ['value' => $value, 'label' => ucfirst($label)])->values(),
                'timing' => collect(BuyerBrief::TIMING)->map(fn ($label, $value) => ['value' => $value, 'label' => ucfirst($label)])->values(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $brief = $this->briefs->save($this->user($request), $request->validate(Briefs::rules()));

        return back()->with('status', $brief->posted_as === 'agent'
            ? 'Saved. Your brief goes live once we have checked your licence, usually within a working day.'
            : 'Your brief is live for 90 days. Sellers and agencies in those suburbs can now answer it.');
    }

    public function update(Request $request, BuyerBrief $brief): RedirectResponse
    {
        $this->owned($request, $brief);
        $this->briefs->save($this->user($request), $request->validate(Briefs::rules()), $brief);

        return back()->with('status', 'Your brief is updated.');
    }

    public function renew(Request $request, BuyerBrief $brief): RedirectResponse
    {
        $this->owned($request, $brief);
        $this->briefs->renew($brief);

        return back()->with('status', 'Your brief is live for another 90 days.');
    }

    public function pause(Request $request, BuyerBrief $brief): RedirectResponse
    {
        $this->owned($request, $brief);
        if ($brief->status === 'live') {
            $brief->forceFill(['status' => 'paused'])->save();
        }

        return back()->with('status', 'Paused. Sellers no longer see it.');
    }

    public function destroy(Request $request, BuyerBrief $brief): RedirectResponse
    {
        $this->owned($request, $brief);
        $brief->delete();

        return back()->with('status', 'Your brief is deleted.');
    }

    public function accept(Request $request, BriefReply $reply): RedirectResponse
    {
        $this->ownedReply($request, $reply);
        $data = $request->validate(['phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/']], ['phone.regex' => 'Enter a phone number, or leave it empty.']);
        $this->briefs->accept($reply, $data['phone'] ?? null);

        return back()->with('status', 'Sent. They now have your name and email and will be in touch.');
    }

    public function decline(Request $request, BriefReply $reply): RedirectResponse
    {
        $this->ownedReply($request, $reply);
        $this->briefs->decline($reply);

        return back()->with('status', 'Thanks. They are not told who you are.');
    }

    public function report(Request $request, BriefReply $reply): RedirectResponse
    {
        $this->ownedReply($request, $reply);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->briefs->reportReply($reply, (string) $data['reason']);

        return back()->with('status', 'Reported. The '.Brand::name().' team will look at it.');
    }

    private function owned(Request $request, BuyerBrief $brief): void
    {
        abort_unless($brief->user_id === $this->user($request)->id, 404);
    }

    private function ownedReply(Request $request, BriefReply $reply): void
    {
        abort_unless($reply->brief->user_id === $this->user($request)->id && $reply->status !== 'removed', 404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
