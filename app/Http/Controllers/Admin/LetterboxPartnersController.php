<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Campaigns\Models\LetterboxPartner;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Letterbox partners in the Get Help marketplace (Sprint 12.5), set up by the SoldSolo team. */
class LetterboxPartnersController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('areas/admin/letterbox-partners', [
            'partners' => LetterboxPartner::query()->orderBy('name')->get(['id', 'name', 'email', 'states', 'postcard_cents_per_100', 'dl_cents_per_100', 'minimum', 'turnaround_days', 'active']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        LetterboxPartner::query()->create($this->data($request));

        return back()->with('status', 'Partner added.');
    }

    public function update(Request $request, int $partner): RedirectResponse
    {
        LetterboxPartner::query()->findOrFail($partner)->update($this->data($request));

        return back()->with('status', 'Saved.');
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:190'],
            'states' => ['required', 'array', 'min:1'], 'states.*' => ['in:NSW,VIC,QLD,SA,WA,TAS,ACT,NT'],
            'postcard_cents_per_100' => ['required', 'integer', 'min:100', 'max:100000'], 'dl_cents_per_100' => ['required', 'integer', 'min:100', 'max:100000'],
            'minimum' => ['required', 'integer', 'min:100', 'max:20000'], 'turnaround_days' => ['required', 'integer', 'min:1', 'max:30'], 'active' => ['boolean'],
        ]);
    }
}
