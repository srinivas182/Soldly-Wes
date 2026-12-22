<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyInvitation;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Onboarding\TeamInvitations;
use App\Domain\Agency\Seats\AgentSeats;
use App\Domain\Agency\Subscriptions\PlanLimits;
use App\Domain\Marketing\Models\AgencyPlan;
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
            // Sprint 51.5: each agent's plan and who pays.
            'seats' => app(AgentSeats::class)->forAgency($agency),
            'agentPlans' => app(AgentSeats::class)->plans($agency->subscription?->plan)->map(fn (AgencyPlan $p) => [
                'slug' => $p->slug,
                'name' => $p->name,
                'price_cents' => $agency->subscription?->interval === BillingInterval::Year ? $p->extra_agent_yearly_cents : $p->extra_agent_monthly_cents,
            ])->values(),
            'interval' => $agency->subscription !== null ? $agency->subscription->interval->value : 'month',
            'trial' => $agency->subscription?->status === SubscriptionStatus::Trialing,
            'agentsPay' => $agency->agents_pay, // Sprint 53.6: who pays for agents who join from now on
        ]);
    }

    /** Sprint 53.6: who pays for agents who join from now on. Agents already on the team keep their setting. */
    public function setAgentsPay(Request $request): RedirectResponse
    {
        abort_unless($this->current->role()?->canManageTeam() === true, 403);
        $data = $request->validate(['agents_pay' => ['required', Rule::in([AgencyMembership::PAID_BY_AGENCY, AgencyMembership::PAID_BY_AGENT])]]);
        $this->agency()->forceFill(['agents_pay' => $data['agents_pay']])->save();

        return back()->with('status', $data['agents_pay'] === AgencyMembership::PAID_BY_AGENT
            ? 'Saved. Agents who join from now on pay for their own plan.'
            : 'Saved. Agents who join from now on are on your agency’s bill.');
    }

    /** The principal sets an agent's plan and who pays for it (Sprint 51.5). */
    public function setPlan(Request $request, AgencyMembership $membership, AgentSeats $seats): RedirectResponse
    {
        abort_unless($this->current->role()?->canManageTeam() === true, 403);
        $agency = $this->agency();
        abort_unless($membership->agency_id === $agency->id, 404);
        $data = $request->validate(['plan' => ['nullable', 'string', 'exists:agency_plans,slug'], 'paid_by' => ['required', Rule::in([AgencyMembership::PAID_BY_AGENCY, AgencyMembership::PAID_BY_AGENT])]]);
        $plan = isset($data['plan']) ? AgencyPlan::query()->where('slug', $data['plan'])->first() : null;
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $seats->set($agency, $membership, $plan, $data['paid_by'], $user);

        return back()->with('status', 'Saved. '.($data['paid_by'] === AgencyMembership::PAID_BY_AGENT ? $membership->user?->name.' will be asked to add their card.' : 'It’s on your agency’s bill.'));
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
