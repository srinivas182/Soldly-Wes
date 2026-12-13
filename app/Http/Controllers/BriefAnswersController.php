<?php

namespace App\Http\Controllers;

use App\Domain\Buyer\Briefs;
use App\Domain\Buyer\Models\BriefReply;
use App\Domain\Buyer\Models\BuyerBrief;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Buyer-wanted briefs for sellers and agencies: anonymous cards for the suburbs around their homes,
 * answered with a home through SoldSolo.
 */
class BriefAnswersController extends Controller
{
    public static function routes(string $area): void
    {
        Route::get('briefs', [self::class, 'index'])->defaults('area', $area)->name('briefs.index');
        Route::post('briefs/{brief}/reply', [self::class, 'reply'])->defaults('area', $area)->whereNumber('brief')->middleware('throttle:20,1')->name('briefs.reply');
        Route::post('briefs/{brief}/report', [self::class, 'report'])->defaults('area', $area)->whereNumber('brief')->middleware('throttle:10,1')->name('briefs.report');
    }

    public function __construct(private readonly Briefs $briefs, private readonly CurrentAgency $agency) {}

    /**
     * @return array<string, mixed>
     */
    public function data(User $user, ?int $agencyId): array
    {
        $area = $this->briefs->area($user, $agencyId);
        $replied = BriefReply::query()->where('sender_user_id', $user->id)->get()->keyBy('buyer_brief_id');
        $homes = Listing::acrossAgencies()->where('listing_type', ListingType::Sale->value)
            ->when($agencyId !== null, fn ($q) => $q->where('agency_id', $agencyId), fn ($q) => $q->where('seller_id', $user->id))
            ->whereIn('status', [ListingStatus::Active->value, ListingStatus::Draft->value, ListingStatus::PendingApproval->value])->latest('id')->get();

        return [
            'briefs' => $this->briefs->visibleIn($area, $user->id)->map(fn (BuyerBrief $b) => [
                'id' => $b->id,
                'summary' => $b->summary(),
                'note' => $b->note,
                'posted' => $b->created_at?->setTimezone('Australia/Sydney')->format('j M'),
                'my_reply' => ($r = $replied->get($b->id)) === null ? null : ['kind' => $r->kind, 'status' => in_array($r->status, ['reported', 'removed'], true) ? 'declined' : $r->status],
            ])->values(),
            'homes' => $homes->map(fn (Listing $l) => ['id' => $l->public_id, 'address' => $l->displayAddress(), 'live' => $l->status === ListingStatus::Active])->values(),
            'replies_left' => $this->briefs->repliesLeft($user),
            'can_reply' => $agencyId === null || $this->briefs->agencyCanReply($agencyId),
        ];
    }

    public function index(Request $request): Response
    {
        $area = $this->area($request);

        return Inertia::render('briefs/answer', ['area' => $area, ...$this->data($this->authUser($request), $area === 'seller' ? null : $this->agency->id())]);
    }

    public function reply(Request $request, BuyerBrief $brief): RedirectResponse
    {
        $area = $this->area($request);
        $data = $request->validate([
            'kind' => ['required', 'in:listing,preview,offmarket'],
            'listing' => ['nullable', 'string', 'size:26'],
            'text' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->briefs->reply($brief, $this->authUser($request), [
            'kind' => (string) $data['kind'],
            'listing' => isset($data['listing']) ? (string) $data['listing'] : null,
            'text' => isset($data['text']) ? (string) $data['text'] : null,
        ], $area === 'seller' ? null : $this->agency->id());

        return back()->with('status', 'Sent through '.Brand::name().'. If the buyer is interested, you will get their name and email.');
    }

    public function report(Request $request, BuyerBrief $brief): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $user = $this->authUser($request);
        abort_unless(in_array($brief->id, $this->briefs->visibleIn($this->briefs->area($user, $this->area($request) === 'seller' ? null : $this->agency->id()), $user->id)->pluck('id')->all(), true), 404);
        $this->briefs->reportBrief($brief, $user, (string) $data['reason']);

        return back()->with('status', 'Reported. The '.Brand::name().' team will look at it.');
    }

    private function area(Request $request): string
    {
        $area = (string) $request->route('area');
        abort_unless(in_array($area, ['seller', 'agency'], true), 404);

        return $area;
    }
}
