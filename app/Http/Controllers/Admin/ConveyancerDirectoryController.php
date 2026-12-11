<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Sale\Models\DirectoryConveyancer;
use App\Domain\Shared\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The "Find a conveyancer" directory sellers see, kept by the SoldSolo team. */
class ConveyancerDirectoryController extends Controller
{
    private const STATES = ['NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'];

    public function index(): Response
    {
        return Inertia::render('admin/conveyancers', [
            'conveyancers' => DirectoryConveyancer::query()->orderBy('firm')->get()->map(fn (DirectoryConveyancer $d) => [
                'id' => $d->id, 'name' => $d->name, 'firm' => $d->firm, 'states' => $d->states, 'email' => $d->email,
                'phone' => $d->phone, 'website' => $d->website, 'referral_note' => $d->referral_note, 'is_active' => $d->is_active,
            ])->values(),
            'states' => self::STATES,
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'firm' => ['required', 'string', 'max:190'],
            'states' => ['required', 'array', 'min:1'],
            'states.*' => [Rule::in(self::STATES)],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'url', 'max:255'],
            'referral_note' => ['nullable', 'string', 'max:500'],
        ]);
        $row = DirectoryConveyancer::query()->create([...$data, 'states' => array_values($data['states']), 'is_active' => true]);
        $audit->log('directory.conveyancer_added', $row, [], ['firm' => $row->firm], $this->authUser($request));

        return back()->with('status', $row->firm.' added.');
    }

    public function toggle(Request $request, int $conveyancer, AuditLogger $audit): RedirectResponse
    {
        $row = DirectoryConveyancer::query()->findOrFail($conveyancer);
        $row->forceFill(['is_active' => ! $row->is_active])->save();
        $audit->log('directory.conveyancer_'.($row->is_active ? 'shown' : 'hidden'), $row, [], [], $this->authUser($request));

        return back()->with('status', $row->firm.($row->is_active ? ' is shown to sellers again.' : ' is hidden from sellers.'));
    }
}
