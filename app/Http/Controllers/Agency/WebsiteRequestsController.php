<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Site\Requests\WebsiteAddon;
use App\Domain\Site\Requests\WebsiteChangeRequest;
use App\Domain\Site\Requests\WebsiteRequests;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Leave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The agency asks for website changes, approves and pays quotes, and buys add-ons (Sprint 30.4). */
class WebsiteRequestsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly WebsiteRequests $requests) {}

    public static function routes(): void
    {
        Route::get('website/requests', [self::class, 'index'])->name('website.requests.index');
        Route::post('website/requests', [self::class, 'store'])->middleware('throttle:10,1')->name('website.requests.store');
        Route::post('website/requests/{changeRequest}/pay', [self::class, 'pay'])->middleware('throttle:checkout')->name('website.requests.pay');
        Route::post('website/requests/{changeRequest}/cancel', [self::class, 'cancel'])->name('website.requests.cancel');
        Route::post('website/addons/{addon}/buy', [self::class, 'buyAddon'])->middleware('throttle:checkout')->name('website.addons.buy');
    }

    public function index(Request $request): Response
    {
        $agency = $this->agency();
        $rows = WebsiteChangeRequest::query()->where('agency_id', $agency->id)->latest('id')->get();
        $owned = $rows->whereIn('status', ['paid', 'in_progress', 'done'])->pluck('website_addon_id')->filter()->all();

        return Inertia::render('areas/agency/website-requests', [
            'requests' => $rows->map(fn (WebsiteChangeRequest $r) => [
                'id' => $r->public_id,
                'title' => $r->title,
                'details' => $r->details,
                'page' => $r->page,
                'urgent' => $r->urgent,
                'status' => $r->status,
                'status_label' => WebsiteChangeRequest::STATUSES[$r->status] ?? $r->status,
                'quote_cents' => $r->quote_cents,
                'quote_days' => $r->quote_days,
                'quote_note' => $r->quote_note,
                'done_note' => $r->done_note,
                'screenshot' => $r->screenshotUrl(),
                'created_at' => $r->created_at->toIso8601String(),
            ])->values(),
            'addons' => WebsiteAddon::query()->active()->orderBy('name')->get()->map(fn (WebsiteAddon $a) => [
                'id' => $a->id, 'name' => $a->name, 'summary' => $a->summary, 'price_cents' => $a->price_cents, 'owned' => in_array($a->id, $owned, true),
            ])->values(),
            'returned' => $request->query('checkout'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'details' => ['required', 'string', 'max:5000'],
            'page' => ['nullable', 'string', 'max:160'],
            'urgent' => ['boolean'],
            'screenshot' => ['nullable', 'image', 'max:5120'],
        ], ['title.required' => 'Say in a few words what you want changed.', 'details.required' => 'Describe the change, so we can quote it.']);

        $this->requests->submit($this->agency(), $this->user($request), [
            'title' => (string) $data['title'],
            'details' => (string) $data['details'],
            'page' => isset($data['page']) ? (string) $data['page'] : null,
            'urgent' => (bool) ($data['urgent'] ?? false),
        ], $request->file('screenshot'));

        return back()->with('status', 'request-sent');
    }

    public function pay(Request $request, WebsiteChangeRequest $changeRequest): HttpResponse
    {
        $model = $this->own($changeRequest);
        $url = $this->requests->pay($model, $this->user($request), url('/agency/website/requests?checkout=done'), url('/agency/website/requests?checkout=cancelled'));

        return Leave::to($url);
    }

    public function cancel(Request $request, WebsiteChangeRequest $changeRequest): RedirectResponse
    {
        $this->requests->cancel($this->own($changeRequest), $this->user($request));

        return back()->with('status', 'request-cancelled');
    }

    public function buyAddon(Request $request, WebsiteAddon $addon): HttpResponse
    {
        $url = $this->requests->buyAddon($this->agency(), $addon, $this->user($request), url('/agency/website/requests?checkout=done'), url('/agency/website/requests?checkout=cancelled'));

        return Leave::to($url);
    }

    private function own(WebsiteChangeRequest $request): WebsiteChangeRequest
    {
        abort_unless($request->agency_id === $this->agency()->id, 404);

        return $request;
    }

    private function agency(): Agency
    {
        $agency = $this->current->get();
        abort_if($agency === null, 403);

        return $agency;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
