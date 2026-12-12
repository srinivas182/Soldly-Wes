<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every listing on SoldSolo, from agencies and private sellers, in one searchable list (Sprint 21.1).
 * Read-only: decisions about a listing are made in Approvals and Trust & safety.
 */
class ListingsController extends Controller
{
    private const LIVE = ['active', 'under_offer'];

    public function index(Request $request, PublicListings $public): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:all,live,pending_approval,draft,sold,leased,withdrawn,off_market,archived'],
            'owner' => ['nullable', 'in:all,private,agency'],
            'state' => ['nullable', 'in:all,NSW,VIC,QLD,SA,WA,TAS,ACT,NT'],
        ]);
        $q = trim((string) ($filters['q'] ?? ''));
        $status = $filters['status'] ?? 'all';
        $owner = $filters['owner'] ?? 'all';
        $state = $filters['state'] ?? 'all';

        $query = Listing::acrossAgencies()
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.mb_strtolower($q).'%';
                $query->where(fn ($w) => $w->whereRaw("lower(concat_ws(' ', unit_number, street_number, street_name, suburb_name, state, postcode)) like ?", [$like])
                    ->orWhereRaw('lower(headline) like ?', [$like])->orWhere('public_id', mb_strtolower($q))->orWhere('postcode', $q));
            })
            ->when($status === 'live', fn ($w) => $w->whereIn('status', self::LIVE))
            ->when(! in_array($status, ['all', 'live'], true), fn ($w) => $w->where('status', $status))
            ->when($owner === 'private', fn ($w) => $w->where(fn ($p) => $p->whereNull('agency_id')->orWhereNotNull('seller_id'))) // incl. sellers on agencies' storefronts (Sprint 23.1)
            ->when($owner === 'agency', fn ($w) => $w->whereNotNull('agency_id')->whereNull('seller_id'))
            ->when($state !== 'all', fn ($w) => $w->where('state', $state));

        $page = (clone $query)->with('seller:id,name,email')->latest('id')->paginate(25)->withQueryString();
        $agencies = Agency::query()->whereIn('id', collect($page->items())->pluck('agency_id')->filter()->unique())->pluck('name', 'id');
        $storefronts = Storefront::query()->get()->keyBy(fn (Storefront $s) => $s->is_house ? 'house' : (string) $s->agency_id);

        return Inertia::render('admin/listings', [
            'filters' => ['q' => $q, 'status' => $status, 'owner' => $owner, 'state' => $state],
            'counts' => [
                'all' => Listing::acrossAgencies()->count(),
                'live' => Listing::acrossAgencies()->whereIn('status', self::LIVE)->count(),
                'private' => Listing::acrossAgencies()->where(fn ($p) => $p->whereNull('agency_id')->orWhereNotNull('seller_id'))->count(),
            ],
            'listings' => [
                'data' => collect($page->items())->map(function (Listing $l) use ($agencies, $storefronts, $public): array {
                    $storefront = $storefronts->get($l->agency_id === null ? 'house' : (string) $l->agency_id);
                    $live = in_array($l->status->value, self::LIVE, true) || $l->status === ListingStatus::Sold;

                    return [
                        'id' => $l->public_id,
                        'address' => $l->displayAddress(),
                        'state' => $l->state,
                        'type' => $l->listing_type->value,
                        'status' => $l->status->value,
                        'statusLabel' => $l->status->label(),
                        'price' => $l->price_display,
                        'owner' => $l->seller_id === null ? (string) ($agencies[$l->agency_id] ?? 'Agency')
                            : 'Private seller: '.($l->seller->name ?? 'account deleted').($l->agency_id !== null ? ' (on '.($agencies[$l->agency_id] ?? 'an agency').'\'s storefront)' : ''),
                        'private' => $l->seller_id !== null || $l->agency_id === null,
                        'listed_at' => $l->listed_at?->toIso8601String(),
                        'updated_at' => $l->updated_at?->toIso8601String(),
                        'publicUrl' => $live && $storefront !== null ? $storefront->url($public->path($l)) : null,
                    ];
                })->all(),
                'total' => $page->total(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
            ],
        ]);
    }
}
