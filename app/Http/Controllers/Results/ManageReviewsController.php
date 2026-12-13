<?php

namespace App\Http\Controllers\Results;

use App\Domain\Sale\Results\SaleResults;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Sale\Results\SaleReviews;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Verified reviews for the agency (principals and admins) and, for private sales, SoldSolo's staff
 * (Sprint 17.2): read them, reply in public, report one that breaks the rules. Moderators decide.
 */
class ManageReviewsController extends Controller
{
    public function __construct(private readonly SaleReviews $reviews) {}

    public function agency(CurrentAgency $current, SaleResults $results): Response
    {
        $agency = $current->get();
        abort_if($agency === null, 404);

        return Inertia::render('areas/agency/reviews', [
            'results' => $results->for($agency->id),
            'reviews' => SaleReview::query()->with('listing')->where('agency_id', $agency->id)->whereIn('status', ['live', 'removed'])->latest('submitted_at')->limit(100)->get()
                ->map(fn (SaleReview $r) => [...$r->toPublicArray(), 'status' => $r->status, 'reported' => $r->reported_at !== null, 'removed_reason' => $r->removed_reason])->values(),
            'asked' => SaleReview::query()->where('agency_id', $agency->id)->where('status', 'requested')->count(),
        ]);
    }

    public function reply(Request $request, SaleReview $review, CurrentAgency $current): RedirectResponse
    {
        $this->authorizeFor($request, $review, $current);
        $data = $request->validate(['reply' => ['required', 'string', 'max:2000']]);
        $this->reviews->reply($review, (string) $data['reply'], $this->user($request));

        return back()->with('status', 'Your reply is live.');
    }

    public function report(Request $request, SaleReview $review, CurrentAgency $current): RedirectResponse
    {
        $this->authorizeFor($request, $review, $current);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], ['reason.min' => 'Say which review rule it breaks.']);
        $this->reviews->report($review, (string) $data['reason'], $this->user($request));

        return back()->with('status', 'Reported. It stays up while '.Brand::name().' looks at it.');
    }

    /** SoldSolo staff moderate any review, and reply for SoldSolo on private sales. */
    public function moderate(Request $request, SaleReview $review): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:keep,remove'], 'reason' => ['nullable', 'string', 'max:500']]);
        $this->reviews->moderate($review, $data['decision'] === 'remove', $data['reason'] ?? null, $this->user($request));

        return back()->with('status', $data['decision'] === 'remove' ? 'Review removed.' : 'Review kept.');
    }

    public function soldlyReply(Request $request, SaleReview $review): RedirectResponse
    {
        abort_unless($review->agency_id === null, 403);
        $data = $request->validate(['reply' => ['required', 'string', 'max:2000']]);
        $this->reviews->reply($review, (string) $data['reply'], $this->user($request));

        return back()->with('status', 'Reply posted for '.Brand::name().'.');
    }

    private function authorizeFor(Request $request, SaleReview $review, CurrentAgency $current): void
    {
        abort_unless($review->agency_id !== null && $review->agency_id === $current->get()?->id, 404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
