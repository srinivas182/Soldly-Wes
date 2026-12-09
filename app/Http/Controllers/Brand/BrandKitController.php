<?php

namespace App\Http\Controllers\Brand;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Brand\AgentBranding;
use App\Domain\Brand\BrandKits;
use App\Domain\Brand\Fonts;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Brand and marketing" → Brand kit (Sprint 12.1): the agency's kit, office kits on the Network
 * plan, headshots waiting for approval and everyone's email signature. Principals and admins only.
 */
class BrandKitController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly BrandKits $kits, private readonly AgentBranding $agents) {}

    public function show(Request $request): Response
    {
        $agency = $this->agency();
        $office = $this->office($request, $agency);
        $kit = $office !== null ? $this->kits->officeKit($agency, $office) : $this->kits->agencyKit($agency);
        $brand = $this->kits->resolve($agency, $office?->id);
        $members = $agency->members()->orderBy('name')->get();
        $profiles = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->get()->keyBy('user_id');

        return Inertia::render('areas/agency/marketing/brand', [
            'kit' => $this->kits->present($kit),
            'brand' => $brand->toArray(),
            'office' => $office !== null ? ['id' => $office->id, 'name' => $office->name] : null,
            'offices' => $agency->offices()->orderBy('name')->get(['id', 'name'])->map(fn (Office $o) => ['id' => $o->id, 'name' => $o->name])->values(),
            'officesAllowed' => $this->kits->officesAllowed($agency),
            'lockable' => BrandKits::LOCKABLE,
            'fonts' => Fonts::options(),
            'agency' => ['name' => $agency->name, 'phone' => $agency->phone, 'email' => $agency->email],
            'pendingPhotos' => $profiles->filter(fn (AgentProfile $p) => $p->pending_photo_path !== null)->map(fn (AgentProfile $p) => [
                'id' => $p->id, 'name' => $members->firstWhere('id', $p->user_id)->name ?? '', 'url' => Storage::disk('public')->url((string) $p->pending_photo_path),
            ])->values(),
            'signatures' => $members->map(fn (User $u) => [
                'user_id' => $u->id, 'name' => $u->name,
                'html' => $this->agents->signature($this->kits->resolve($agency, $profiles->get($u->id)?->office_id), $u, $profiles->get($u->id)),
            ])->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        $office = $this->office($request, $agency);
        $data = $request->validate(BrandKits::rules($office !== null));
        $kit = $office !== null ? $this->kits->officeKit($agency, $office) : $this->kits->agencyKit($agency);
        $files = [];
        foreach (['logo', 'logo_reversed', 'icon', 'hero'] as $field) {
            $files[$field] = $request->file($field);
        }
        /** @var User $user */
        $user = $request->user();
        $this->kits->update($kit, $data, $files, $user);

        return back()->with('status', $office !== null ? "{$office->name}'s brand is saved. Its live listings' pieces are being remade." : 'Your brand kit is saved. Your live listings\' pieces are being remade.');
    }

    public function photo(Request $request, int $profile): RedirectResponse
    {
        $agency = $this->agency();
        $p = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->whereKey($profile)->firstOrFail();
        $approve = $request->validate(['approve' => ['required', 'boolean']])['approve'];
        /** @var User $user */
        $user = $request->user();
        $this->agents->decide($p, (bool) $approve, $user);

        return back()->with('status', $approve ? 'Headshot approved.' : 'Headshot declined. The agent can upload another.');
    }

    private function office(Request $request, Agency $agency): ?Office
    {
        $id = $request->integer('office');
        if ($id === 0) {
            return null;
        }
        abort_unless($this->kits->officesAllowed($agency), 403, 'Office brand kits are part of the Network plan.');

        return Office::query()->where('agency_id', $agency->id)->whereKey($id)->firstOrFail();
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }
}
