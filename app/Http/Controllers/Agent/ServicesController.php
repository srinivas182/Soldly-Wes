<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Services\AgentServices;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** An agent sets the services and fees verified sellers see on their profile (Sprint 35.6). */
class ServicesController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly AgentServices $services) {}

    public static function routes(): void
    {
        Route::get('services', [self::class, 'edit'])->name('services');
        Route::put('services', [self::class, 'update'])->middleware('throttle:20,1')->name('services.update');
    }

    private function profile(Request $request): AgentProfile
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);

        return AgentProfile::query()->where('agency_id', $agency->id)->where('user_id', $this->authUser($request)->id)->firstOrFail();
    }

    public function edit(Request $request, AgentDirectory $directory): Response
    {
        $profile = $this->profile($request);

        return Inertia::render('areas/agent/services', [
            'lines' => $this->services->lines($profile),
            'note' => $profile->services_note,
            'max' => AgentServices::MAX,
            'profileUrl' => $directory->path($profile),
            'verifiedLeads' => DB::table('pipeline_deals')->where('agency_id', $profile->agency_id)->where('source', 'services_view')
                ->where('agent_id', $profile->user_id)->where('created_at', '>=', now()->subDays(30))->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['array', 'max:'.AgentServices::MAX], 'lines.*.name' => ['required', 'string', 'max:80'], 'lines.*.price' => ['required', 'string', 'max:80'],
            'lines.*.includes' => ['nullable', 'string', 'max:1200'], 'note' => ['nullable', 'string', 'max:500'],
        ], ['lines.*.name.required' => 'Give each service a name.', 'lines.*.price.required' => 'Add a price or fee, for example “2.2% incl. GST”.']);
        /** @var list<array{name: string, price: string, includes?: string|null}> $lines */
        $lines = array_values((array) ($data['lines'] ?? []));
        $this->services->save($this->profile($request), $lines, $data['note'] ?? null, $this->authUser($request));

        return back()->with('status', 'Your services are saved.');
    }
}
