<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Geo\Jobs\RefreshSuburbList;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\PlaceQuery;
use App\Domain\Geo\SuburbList;
use App\Domain\Shared\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Admin, Platform, Suburbs (Sprint 29.9): the suburb list everyone searches, and its Refresh button. */
class SuburbsController extends Controller
{
    public function index(Request $request, SuburbList $list): Response
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:60'], 'state' => ['nullable', 'in:'.implode(',', Suburb::STATES)]]);
        $query = Suburb::query()->orderBy('name')->orderBy('postcode');
        if (($q = trim((string) ($data['q'] ?? ''))) !== '') {
            ['name' => $name, 'postcode' => $postcode] = PlaceQuery::parse($q);
            $like = PlaceQuery::like($name);
            $query->where(function (Builder $w) use ($like, $postcode): void {
                if ($like !== null) {
                    $w->whereRaw("lower(name) like ? escape '!'", [$like]);
                }
                if ($postcode !== null) {
                    $w->where('postcode', $postcode);
                }
            });
        }
        if (! empty($data['state'])) {
            $query->where('state', $data['state']);
        }
        $page = $query->paginate(50)->withQueryString();

        return Inertia::render('admin/suburbs', [
            'status' => $list->status(),
            'full' => SuburbList::FULL_LIST,
            'filters' => ['q' => $data['q'] ?? '', 'state' => $data['state'] ?? ''],
            'states' => Suburb::STATES,
            'suburbs' => [
                'data' => collect($page->items())->map(fn (Suburb $s) => [
                    'id' => $s->id, 'name' => $s->name, 'state' => $s->state, 'postcode' => $s->postcode,
                    'mapped' => $s->latitude !== null && $s->longitude !== null,
                ])->values(),
                'total' => $page->total(), 'current' => $page->currentPage(), 'last' => $page->lastPage(),
                'prev' => $page->previousPageUrl(), 'next' => $page->nextPageUrl(),
            ],
            'canRefresh' => $request->user()?->isSuperAdmin() ?? false,
        ]);
    }

    public function refresh(Request $request, AuditLogger $audit): RedirectResponse
    {
        RefreshSuburbList::dispatch();
        $audit->log('suburbs.refresh_requested', null, [], [], $request->user());

        return back()->with('status', 'suburbs-refreshing');
    }
}
