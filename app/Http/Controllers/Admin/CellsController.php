<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Cells\Cell;
use App\Domain\Cells\Directory;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Cells (Sprint 49.5): every cell, what it serves, and the platform's figures added up. */
class CellsController extends Controller
{
    private const FIGURES = ['mrr_cents', 'paying_agencies', 'agencies', 'agents', 'live_listings'];

    public function __invoke(Directory $directory): Response
    {
        $db = $directory->connection();
        $agencies = $db->table('cell_agencies')->selectRaw('cell_id, count(*) as n')->groupBy('cell_id')->pluck('n', 'cell_id');
        $people = $db->table('cell_people')->selectRaw('cell_id, count(*) as n')->groupBy('cell_id')->pluck('n', 'cell_id');
        $hosts = $db->table('cell_hosts')->selectRaw('cell_id, count(*) as n')->groupBy('cell_id')->pluck('n', 'cell_id');
        $listings = $db->table('listing_index')->selectRaw('cell_id, count(*) as n')->groupBy('cell_id')->pluck('n', 'cell_id');

        // Sprint 49.6: which release each cell is on and how its wave went.
        $releases = $db->table('cells')->get(['id', 'release_tag', 'release_status', 'release_note', 'released_at'])->keyBy('id');

        $totals = array_fill_keys(self::FIGURES, 0);
        $cells = [];
        foreach ($directory->cells() as $id => $cell) {
            $latest = $db->table('cell_metrics')->where('cell_id', (string) $id)->orderByDesc('day')->first(['day', 'figures']);
            $figures = $latest === null ? [] : (array) json_decode((string) $latest->figures, true);
            foreach (self::FIGURES as $key) {
                $totals[$key] += (int) ($figures[$key] ?? 0);
            }
            $cells[] = [
                'id' => (string) $id,
                'name' => $cell->name,
                'status' => $cell->status,
                'wave' => (int) $cell->wave,
                'this_cell' => (string) $id === Cell::id(),
                'reachable' => (string) $id === Cell::id() || $directory->internalUrl((string) $id) !== null,
                'agencies' => (int) ($agencies[$id] ?? 0),
                'people' => (int) ($people[$id] ?? 0),
                'site_addresses' => (int) ($hosts[$id] ?? 0),
                'listings_indexed' => (int) ($listings[$id] ?? 0),
                'release' => ($r = $releases->get($id)) !== null && $r->release_tag !== null ? [
                    'tag' => substr((string) $r->release_tag, 0, 12), 'status' => (string) $r->release_status,
                    'note' => $r->release_note, 'at' => $r->released_at,
                ] : null,
                'figures_day' => $latest?->day,
                'figures' => array_intersect_key($figures, array_flip(self::FIGURES)),
            ];
        }

        return Inertia::render('admin/cells', [
            'cells' => $cells,
            'totals' => $totals,
            'switches' => [
                'router' => (bool) config('cell.router'),
                'global_index' => (bool) config('cell.global_index'),
                'agency_lock' => (string) config('cell.agency_lock'),
                'shared_key' => (string) config('cell.shared_key') !== '',
            ],
        ]);
    }
}
