<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Site\Requests\WebsiteAddon;
use App\Domain\Site\Requests\WebsiteChangeRequest;
use App\Domain\Site\Requests\WebsiteRequests;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: quote, start and finish agencies' website change requests, and run the add-on list (Sprint 30.4). */
class WebsiteRequestsController extends Controller
{
    public function __construct(private readonly WebsiteRequests $requests) {}

    public static function routes(): void
    {
        Route::get('website-requests', [self::class, 'index'])->name('website-requests.index');
        Route::put('website-requests/{changeRequest}/quote', [self::class, 'quote'])->name('website-requests.quote');
        Route::post('website-requests/{changeRequest}/start', [self::class, 'start'])->name('website-requests.start');
        Route::post('website-requests/{changeRequest}/done', [self::class, 'done'])->name('website-requests.done');
        Route::post('website-requests/{changeRequest}/decline', [self::class, 'decline'])->name('website-requests.decline');
        Route::post('website-requests/{changeRequest}/addon', [self::class, 'addon'])->name('website-requests.addon');
        Route::put('website-addons/{addon}', [self::class, 'updateAddon'])->name('website-addons.update');
    }

    public function index(Request $request): Response
    {
        $filter = (string) $request->query('show', 'open');
        $query = WebsiteChangeRequest::query()->with(['agency:id,name', 'requester:id,name', 'addon:id,name'])
            ->when($filter === 'open', fn ($q) => $q->whereIn('status', ['requested', 'quoted', 'paid', 'in_progress']))
            ->orderByRaw("case status when 'paid' then 0 when 'in_progress' then 1 when 'requested' then 2 when 'quoted' then 3 else 4 end")
            ->orderByDesc('urgent')->latest('id');

        return Inertia::render('admin/website-requests', [
            'show' => $filter,
            'requests' => $query->limit(200)->get()->map(fn (WebsiteChangeRequest $r) => [
                'id' => $r->public_id,
                'agency' => $r->agency->name,
                'requester' => $r->requester?->name,
                'title' => $r->title,
                'details' => $r->details,
                'page' => $r->page,
                'urgent' => $r->urgent,
                'status' => $r->status,
                'status_label' => WebsiteChangeRequest::STATUSES[$r->status] ?? $r->status,
                'quote_cents' => $r->quote_cents,
                'quote_days' => $r->quote_days,
                'quote_note' => $r->quote_note,
                'screenshot' => $r->screenshotUrl(),
                'addon' => $r->addon?->name,
                'created_at' => $r->created_at->toIso8601String(),
            ])->values(),
            'addons' => WebsiteAddon::query()->orderBy('name')->get()->map(fn (WebsiteAddon $a) => [
                'id' => $a->id, 'name' => $a->name, 'summary' => $a->summary, 'price_cents' => $a->price_cents, 'active' => $a->active,
                'sold' => WebsiteChangeRequest::query()->where('website_addon_id', $a->id)->whereIn('status', ['paid', 'in_progress', 'done'])->where('id', '!=', (int) $a->made_from_request_id)->count(),
            ])->values(),
        ]);
    }

    public function quote(Request $request, WebsiteChangeRequest $changeRequest): RedirectResponse
    {
        $data = $request->validate([
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->requests->quote($changeRequest, (int) round((float) $data['price'] * 100), isset($data['days']) ? (int) $data['days'] : null, $data['note'] ?? null, $this->user($request));

        return back()->with('status', 'request-quoted');
    }

    public function start(Request $request, WebsiteChangeRequest $changeRequest): RedirectResponse
    {
        $this->requests->start($changeRequest, $this->user($request));

        return back()->with('status', 'request-started');
    }

    public function done(Request $request, WebsiteChangeRequest $changeRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->requests->finish($changeRequest, $data['note'] ?? null, $this->user($request));

        return back()->with('status', 'request-done');
    }

    public function decline(Request $request, WebsiteChangeRequest $changeRequest): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Tell the agency why.']);
        $this->requests->decline($changeRequest, (string) $data['reason'], $this->user($request));

        return back()->with('status', 'request-declined');
    }

    public function addon(Request $request, WebsiteChangeRequest $changeRequest): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'summary' => ['required', 'string', 'max:300'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);
        $this->requests->offerAsAddon($changeRequest, (string) $data['name'], (string) $data['summary'], (int) round((float) $data['price'] * 100), $this->user($request));

        return back()->with('status', 'addon-created');
    }

    public function updateAddon(Request $request, WebsiteAddon $addon): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'summary' => ['required', 'string', 'max:300'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'active' => ['boolean'],
        ]);
        $addon->update(['name' => $data['name'], 'summary' => $data['summary'], 'price_cents' => (int) round((float) $data['price'] * 100), 'active' => $request->boolean('active')]);

        return back()->with('status', 'addon-saved');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
