<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyInvitation;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Onboarding\TeamInvitations;
use App\Domain\Agency\Subscriptions\PlanLimits;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The agency's team: members, pending invitations and the plan's member limit. */
class TeamController extends Controller
{
    public function __construct(private readonly CurrentAgency $current) {}

    public function index(PlanLimits $limits): Response
    {
        $agency = $this->agency()->load('subscription.plan');

        return Inertia::render('areas/agency/team', [
            'members' => $agency->memberships()->with('user')->where('status', 'active')->orderBy('joined_at')->get()
                ->map(fn (AgencyMembership $m) => [
                    'id' => $m->id,
                    'name' => (string) $m->user?->name,
                    'email' => (string) $m->user?->email,
                    'role' => $m->role->value,
                    'role_label' => $m->role->label(),
                ])->values(),
            'invitations' => $agency->invitations()->pending()->latest()->get()
                ->map(fn (AgencyInvitation $i) => [
                    'id' => $i->id,
                    'email' => $i->email,
                    'role_label' => $i->role->label(),
                    'expires_at' => $i->expires_at->toIso8601String(),
                ])->values(),
            'roles' => collect(AgencyRole::cases())->map(fn (AgencyRole $r) => ['value' => $r->value, 'label' => $r->label()])->values(),
            'limit' => $agency->subscription?->plan->max_members,
            'used' => $limits->members($agency),
            'canManage' => $this->current->role()?->canManageTeam() === true,
        ]);
    }

    public function invite(Request $request, TeamInvitations $invitations): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::enum(AgencyRole::class)],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $invitations->invite($this->agency()->load('subscription.plan'), $data['email'], AgencyRole::from($data['role']), $user);

        return back()->with('status', 'invitation-sent');
    }

    public function revoke(Request $request, int $invitation, TeamInvitations $invitations): RedirectResponse
    {
        $model = $this->agency()->invitations()->whereNull('accepted_at')->findOrFail($invitation);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $invitations->revoke($model, $user);

        return back()->with('status', 'invitation-revoked');
    }

    private function agency(): Agency
    {
        $agency = $this->current->get();
        abort_if($agency === null, 403);

        return $agency;
    }
}
