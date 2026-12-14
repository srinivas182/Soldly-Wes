<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Network\LicenceRules;
use App\Domain\Network\Models\MembershipType;
use App\Domain\Network\Models\Network;
use App\Domain\Network\Models\NetworkLicensee;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\NetworkMembers;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Running a network of independent agents (Sprint 18.1): settings, membership types, licensees and applications. */
class NetworkController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly NetworkMembers $members, private readonly LicenceRules $rules, private readonly AuditLogger $audit) {}

    /** Inside the agency area, for principals and admins. */
    public static function routes(): void
    {
        Route::get('network', [self::class, 'index'])->name('network');
        Route::put('network', [self::class, 'settings'])->name('network.settings');
        Route::post('network/types', [self::class, 'storeType'])->name('network.types.store');
        Route::put('network/types/{type}', [self::class, 'updateType'])->whereNumber('type')->name('network.types.update');
        Route::put('network/licensees', [self::class, 'licensees'])->name('network.licensees');
        Route::post('network/members/{member}/check', [self::class, 'check'])->whereNumber('member')->name('network.members.check');
        Route::post('network/members/{member}/{action}', [self::class, 'decide'])->whereNumber('member')->whereIn('action', ['approve', 'decline', 'pause', 'resume', 'end'])->name('network.members.decide');
    }

    public function index(): Response
    {
        $agency = $this->agency();
        $network = $this->members->network($agency);
        $team = AgencyMembership::query()->where('agency_id', $agency->id)->where('status', 'active')->with('user')->get()
            ->map(fn (AgencyMembership $m) => ['id' => $m->user_id, 'name' => (string) $m->user?->name])->sortBy('name')->values();

        return Inertia::render('areas/agency/network', [
            'available' => $this->members->available($agency),
            'network' => ['enabled' => $network->enabled, 'join_open' => $network->join_open, 'countries' => $network->countries ?? ['AU'], 'intro' => $network->intro, 'agreement_title' => $network->agreement_title,
                'agreement_body' => $network->agreement_body, 'default_agreement' => Brand::text((string) config('network.default_agreement')), 'agreement_version' => $network->agreement_version,
                'join_url' => $agency->storefront?->url('/join-our-network'), 'payments_ready' => $this->members->connectedAccount($agency) !== null,
                'platform_fee_percent' => (float) config('network.platform_fee_percent')],
            'types' => MembershipType::query()->where('agency_id', $agency->id)->orderBy('position')->orderBy('id')->get()->map->toPublicArray()->values(),
            'licensees' => NetworkLicensee::query()->where('agency_id', $agency->id)->with('user')->get()
                ->map(fn (NetworkLicensee $l) => ['state' => $l->state, 'user_id' => $l->user_id, 'name' => $l->user->name, 'licence_number' => $l->licence_number])->values(),
            'team' => $team,
            'states' => collect(LicenceRules::states($agency->id))->map(fn (array $s, string $code) => ['code' => $code, 'name' => $s['name'], 'regulator' => $s['regulator']])->values(),
            'members' => NetworkMember::query()->where('agency_id', $agency->id)->whereNotIn('status', ['declined', 'left'])->with(['type', 'supervisor'])
                ->orderByRaw("case status when 'applied' then 0 when 'approved' then 1 when 'paused' then 2 else 3 end")->orderBy('name')->get()
                ->map(fn (NetworkMember $m) => $this->row($m))->values(),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        $data = $request->validate([
            'enabled' => ['boolean'], 'join_open' => ['boolean'], 'intro' => ['nullable', 'string', 'max:3000'],
            'agreement_title' => ['required', 'string', 'max:160'], 'agreement_body' => ['nullable', 'string', 'max:30000'],
            'countries' => ['array'], 'countries.*' => [Rule::in(['AU', 'US'])],
        ]);
        $data['countries'] = array_values(array_unique(['AU', ...($data['countries'] ?? [])]));
        if (($data['enabled'] ?? false) && ! $this->members->available($agency)) {
            return back()->withErrors(['enabled' => 'Running a network is part of the Network plan. Change your plan in Billing first.']);
        }
        $network = $this->members->network($agency);
        $before = $network->agreement_title."\n".$network->agreementText();
        $network->fill($data);
        if ($network->agreement_title."\n".$network->agreementText() !== $before) {
            $network->agreement_version++; // new members sign the new version; existing members keep theirs
        }
        $network->save();
        $this->audit->log('network.settings', $agency, [], ['enabled' => $network->enabled, 'join_open' => $network->join_open, 'agreement_version' => $network->agreement_version], $this->user($request));

        return back()->with('status', 'Network settings saved.');
    }

    public function storeType(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        MembershipType::query()->create([...$this->typeData($request), 'agency_id' => $agency->id, 'position' => MembershipType::query()->where('agency_id', $agency->id)->count()]);

        return back()->with('status', 'Membership type added.');
    }

    public function updateType(Request $request, int $type): RedirectResponse
    {
        $model = MembershipType::query()->where('agency_id', $this->agency()->id)->findOrFail($type);
        $model->update($this->typeData($request));

        return back()->with('status', 'Membership type saved. New fees apply to agents who join from now; tell existing members before changing theirs.');
    }

    public function licensees(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        $data = $request->validate([
            'licensees' => ['present', 'array', 'max:8'],
            'licensees.*.state' => ['required', 'distinct', Rule::in(array_keys(LicenceRules::states($agency->id)))],
            'licensees.*.user_id' => ['required', 'integer'],
            'licensees.*.licence_number' => ['required', 'string', 'max:40'],
        ]);
        $team = AgencyMembership::query()->where('agency_id', $agency->id)->where('status', 'active')->pluck('user_id')->all();
        foreach ($data['licensees'] as $i => $row) {
            if (! in_array((int) $row['user_id'], $team, true)) {
                return back()->withErrors(["licensees.{$i}.user_id" => 'Choose someone in your team.']);
            }
        }
        NetworkLicensee::query()->where('agency_id', $agency->id)->whereNotIn('state', array_column($data['licensees'], 'state'))->delete();
        foreach ($data['licensees'] as $row) {
            NetworkLicensee::query()->updateOrCreate(['agency_id' => $agency->id, 'state' => $row['state']], ['user_id' => (int) $row['user_id'], 'licence_number' => $row['licence_number']]);
        }
        $this->audit->log('network.licensees', $agency, [], ['states' => array_column($data['licensees'], 'state')], $this->user($request));

        return back()->with('status', 'Licensees in charge saved.');
    }

    public function check(Request $request, int $member): RedirectResponse
    {
        $model = $this->member($member);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500'], 'confirm' => ['accepted']], ['confirm.accepted' => 'Confirm you found the licence on the public register.']);
        $this->members->recordCheck($model, $this->user($request), $data['note'] ?? null);

        return back()->with('status', 'Licence check recorded.');
    }

    public function decide(Request $request, int $member, string $action): RedirectResponse
    {
        $model = $this->member($member);
        $by = $this->user($request);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        match ($action) {
            'approve' => $this->members->approve($model, $by),
            'decline' => $this->members->decline($model, $by, $note),
            'pause' => $this->members->pause($model, 'network', $by),
            'resume' => $this->members->resume($model, $by),
            default => $this->members->end($model, $by, $note),
        };

        return back()->with('status', match ($action) {
            'approve' => 'Approved. We\'ve emailed them a link to sign the agreement and pay.',
            'decline' => 'Declined, and they\'ve been told.',
            'pause' => 'Paused. They can\'t put listings on the market until you resume them.',
            'resume' => 'Active again.',
            default => 'Membership ended and the monthly fee stopped.',
        });
    }

    /** @return array<string, mixed> */
    private function row(NetworkMember $m): array
    {
        return [
            'id' => $m->id, 'name' => $m->name, 'email' => $m->email, 'mobile' => $m->mobile, 'status' => $m->status, 'status_label' => $m->statusLabel(),
            'type' => $m->type->name, 'fee_cents' => $m->type->monthly_fee_cents, 'state' => $m->state, 'licence_basis' => $m->licence_basis, 'licence_kind' => $m->licence_kind,
            'licence_number' => $m->licence_number, 'licence_expires_at' => $m->licence_expires_at->toDateString(), 'licence_checked_at' => $m->licence_checked_at?->toIso8601String(),
            'licence_check_note' => $m->licence_check_note, 'other_agency' => $m->other_agency, 'abn' => $m->abn, 'pi_insurer' => $m->pi_insurer,
            'pi_expires_at' => $m->pi_expires_at?->toDateString(), 'supervisor' => $m->supervisor?->name, 'subscription_status' => $m->subscription_status,
            'applied_at' => $m->applied_at?->toIso8601String(), 'joined_at' => $m->joined_at?->toIso8601String(),
            'problems' => in_array($m->status, ['applied', 'approved'], true) ? $this->rules->problems($m) : [],
        ];
    }

    /** @return array{name: string, description: string|null, monthly_fee_cents: int, trial_days: int, can_list: bool, active: bool} */
    private function typeData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:500'],
            'monthly_fee' => ['required', 'numeric', 'min:0', 'max:20000'], 'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'can_list' => ['boolean'], 'active' => ['boolean'],
        ]);

        return ['name' => $data['name'], 'description' => $data['description'] ?? null, 'monthly_fee_cents' => (int) round((float) $data['monthly_fee'] * 100),
            'trial_days' => (int) $data['trial_days'], 'can_list' => (bool) ($data['can_list'] ?? false), 'active' => (bool) ($data['active'] ?? true)];
    }

    private function member(int $id): NetworkMember
    {
        return NetworkMember::query()->with(['type', 'agency', 'user'])->where('agency_id', $this->agency()->id)->findOrFail($id);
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
