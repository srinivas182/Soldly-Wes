<?php

namespace App\Http\Controllers\Brand;

use App\Domain\Agency\Models\Agency;
use App\Domain\Brand\AgentBranding;
use App\Domain\Brand\BrandKits;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** "My brand" for agents (Sprint 12.1): headshot, title, mobile, a short line and the email signature. */
class AgentBrandController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly BrandKits $kits, private readonly AgentBranding $agents) {}

    public function show(Request $request): Response
    {
        $agency = Agency::query()->findOrFail($this->current->id());
        /** @var User $user */
        $user = $request->user();
        $profile = $this->agents->profile($agency, $user);
        $url = fn (?string $p): ?string => $p !== null ? Storage::disk('public')->url($p) : null;

        return Inertia::render('areas/agent/brand', [
            'profile' => ['title' => $profile->title, 'phone' => $profile->phone, 'tagline' => $profile->tagline,
                'licence_number' => $profile->licence_number, 'licence_state' => $profile->licence_state ?? $agency->licence_state,
                'licence_expires_at' => $profile->licence_expires_at?->toDateString(),
                'photo_url' => $url($profile->photo_path), 'pending_photo_url' => $url($profile->pending_photo_path)],
            'approveHeadshots' => $this->kits->agencyKit($agency)->approve_headshots,
            'brand' => $this->kits->resolve($agency, $profile->office_id)->toArray(),
            'signature' => $this->agents->signature($this->kits->resolve($agency, $profile->office_id), $user, $profile),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $agency = Agency::query()->findOrFail($this->current->id());
        $data = $request->validate(AgentBranding::rules());
        /** @var User $user */
        $user = $request->user();
        $profile = $this->agents->update($agency, $user, $data, $request->file('photo'));

        return back()->with('status', $profile->pending_photo_path !== null && $request->hasFile('photo')
            ? 'Saved. Your new headshot will show once a principal approves it.' : 'Your details are saved.');
    }
}
