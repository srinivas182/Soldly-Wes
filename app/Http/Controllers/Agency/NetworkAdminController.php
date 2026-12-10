<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Listing\Import\ListingImport;
use App\Domain\Network\LicenceRules;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Models\Prospect;
use App\Domain\Network\NetworkAdmin;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Running the network (Sprint 18.6): recruiting, compliance and onboarding, performance and fees, offboarding. */
class NetworkAdminController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly NetworkAdmin $admin) {}

    public static function routes(): void
    {
        Route::get('network/recruiting', [self::class, 'recruiting'])->name('network.recruiting');
        Route::post('network/prospects', [self::class, 'storeProspect'])->name('network.prospects.store');
        Route::put('network/prospects/{prospect}', [self::class, 'updateProspect'])->whereNumber('prospect')->name('network.prospects.update');
        Route::post('network/prospects/{prospect}/invite', [self::class, 'invite'])->whereNumber('prospect')->middleware('throttle:30,1')->name('network.prospects.invite');
        Route::post('network/prospects/import/{import}', [self::class, 'inviteImport'])->whereNumber('import')->middleware('throttle:5,1')->name('network.prospects.import');
        Route::get('network/compliance', [self::class, 'compliance'])->name('network.compliance');
        Route::get('network/compliance.csv', [self::class, 'complianceCsv'])->name('network.compliance.csv');
        Route::post('network/members/{member}/training', [self::class, 'training'])->whereNumber('member')->name('network.members.training');
        Route::post('network/members/{member}/cpd', [self::class, 'cpd'])->whereNumber('member')->name('network.members.cpd');
        Route::get('network/performance', [self::class, 'performance'])->name('network.performance');
        Route::post('network/members/{member}/offboard', [self::class, 'offboard'])->whereNumber('member')->name('network.members.offboard');
    }

    public function recruiting(): Response
    {
        $agency = $this->agency();

        return Inertia::render('areas/agency/network-recruiting', [
            'prospects' => Prospect::query()->with(['sponsor', 'owner'])->where('agency_id', $agency->id)->latest('updated_at')->limit(300)->get()->map(fn (Prospect $p) => [
                'id' => $p->id, 'name' => $p->name, 'email' => $p->email, 'phone' => $p->phone, 'state' => $p->state, 'current_agency' => $p->current_agency, 'source' => $p->source,
                'sponsor' => $p->sponsor?->name, 'stage' => $p->stage, 'notes' => $p->notes, 'next_action_at' => $p->next_action_at?->toDateString(), 'owner' => $p->owner?->name,
                'invited_at' => $p->invited_at?->toIso8601String(),
            ])->values(),
            'stages' => Prospect::STAGES, 'sources' => Prospect::SOURCES,
            'states' => collect(LicenceRules::states($agency->id))->map(fn (array $s, string $code) => ['code' => $code, 'name' => $s['name']])->values(),
            'join_url' => $agency->storefront?->url('/join-our-network'),
            'imports' => ListingImport::query()->where('agency_id', $agency->id)->latest('id')->limit(5)->get()->map(fn (ListingImport $i) => [
                'id' => $i->id, 'source' => $i->source_name, 'unmatched' => count(array_filter((array) ($i->preview['agents'] ?? []), fn ($a) => ($a['match'] ?? null) === null && ($a['email'] ?? null) !== null)),
            ])->filter(fn (array $i) => $i['unmatched'] > 0)->values(),
        ]);
    }

    public function storeProspect(Request $request): RedirectResponse
    {
        $this->admin->saveProspect($this->agency(), $this->prospectData($request), $this->user($request));

        return back()->with('status', 'Added.');
    }

    public function updateProspect(Request $request, int $prospect): RedirectResponse
    {
        $this->admin->saveProspect($this->agency(), $this->prospectData($request), $this->user($request), $this->prospect($prospect));

        return back()->with('status', 'Saved.');
    }

    public function invite(Request $request, int $prospect): RedirectResponse
    {
        $this->admin->invite($this->prospect($prospect), $this->user($request));

        return back()->with('status', 'Invitation sent.');
    }

    public function inviteImport(Request $request, int $import): RedirectResponse
    {
        $count = $this->admin->inviteFromImport(ListingImport::query()->where('agency_id', $this->agency()->id)->findOrFail($import), $this->user($request));

        return back()->with('status', "Invited {$count} agents from the import. Their listings become theirs when they join.");
    }

    public function compliance(): Response
    {
        $agency = $this->agency();

        return Inertia::render('areas/agency/network-compliance', ['rows' => $this->admin->compliance($agency->id), 'cpd_target' => (float) config('network.cpd_points_target')]);
    }

    public function complianceCsv(): HttpResponse
    {
        return response($this->admin->complianceCsv($this->agency()->id), 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="network-compliance-'.now()->toDateString().'.csv"']);
    }

    public function training(Request $request, int $member): RedirectResponse
    {
        $this->admin->training($this->member($member), (bool) $request->validate(['done' => ['required', 'boolean']])['done'], $this->user($request));

        return back()->with('status', 'Training saved.');
    }

    public function cpd(Request $request, int $member): RedirectResponse
    {
        $this->admin->recordCpd($this->member($member), (float) $request->validate(['points' => ['required', 'numeric', 'min:0', 'max:200']])['points'], $this->user($request));

        return back()->with('status', 'CPD saved.');
    }

    public function performance(): Response
    {
        $agency = $this->agency();

        return Inertia::render('areas/agency/network-performance', [
            ...$this->admin->performance($agency->id),
            'fees' => $this->admin->fees($agency->id),
            'team' => AgencyMembership::query()->where('agency_id', $agency->id)->where('status', 'active')->with('user')->get()
                ->map(fn (AgencyMembership $m) => ['id' => $m->user_id, 'name' => (string) $m->user?->name])->sortBy('name')->values(),
        ]);
    }

    public function offboard(Request $request, int $member): RedirectResponse
    {
        $data = $request->validate(['to_user_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:500'], 'confirm' => ['accepted']],
            ['confirm.accepted' => 'Confirm you want to end their membership and move their work.']);
        $counts = $this->admin->offboard($this->member($member), (int) $data['to_user_id'], $this->user($request), $data['note'] ?? null);

        return back()->with('status', "Done. Moved {$counts['listings']} listings, {$counts['deals']} deals, {$counts['contacts']} contacts and {$counts['referrals']} referrals.");
    }

    /** @return array<string, mixed> */
    private function prospectData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:30'],
            'state' => ['nullable', 'string', 'max:6'], 'current_agency' => ['nullable', 'string', 'max:160'], 'source' => ['nullable', Rule::in(array_keys(Prospect::SOURCES))],
            'stage' => ['nullable', Rule::in(array_keys(Prospect::STAGES))], 'notes' => ['nullable', 'string', 'max:3000'], 'next_action_at' => ['nullable', 'date'],
        ]);
    }

    private function prospect(int $id): Prospect
    {
        return Prospect::query()->with('sponsor')->where('agency_id', $this->agency()->id)->findOrFail($id);
    }

    private function member(int $id): NetworkMember
    {
        return NetworkMember::query()->with(['agency', 'type', 'user'])->where('agency_id', $this->agency()->id)->findOrFail($id);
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
