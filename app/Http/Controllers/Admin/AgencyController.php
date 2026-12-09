<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Onboarding\LicenceVerification;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Super admin: agencies, their plans and trials, and licence checks. */
class AgencyController extends Controller
{
    public function index(Request $request): Response
    {
        $filter = $request->query('filter');

        $agencies = Agency::query()->where('is_sandbox', false)
            ->with(['subscription.plan', 'storefront'])
            ->when($filter === 'licence', fn ($q) => $q->whereNull('licence_verified_at'))
            ->when($filter === 'trial', fn ($q) => $q->whereHas('subscription', fn ($s) => $s->where('status', 'trialing')))
            ->when($filter === 'overdue', fn ($q) => $q->whereHas('subscription', fn ($s) => $s->whereIn('status', ['past_due', 'paused'])))
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Agency $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'legal_name' => $a->legal_name,
                'abn' => $a->abn,
                'abn_checked' => $a->abn_verified_at !== null,
                'gst_registered' => $a->gst_registered,
                'email' => $a->email,
                'phone' => $a->phone,
                'licence_number' => $a->licence_number,
                'licence_state' => $a->licence_state,
                'licence_verified_at' => $a->licence_verified_at?->toIso8601String(),
                'plan' => $a->subscription?->plan->name,
                'interval' => $a->subscription?->interval->value,
                'subscription_status' => $a->subscription?->status->value,
                'subscription_label' => $a->subscription?->status->label(),
                'trial_days_left' => $a->subscription?->trialDaysLeft(),
                'has_card' => $a->subscription?->hasCard() ?? false,
                'storefront_url' => $a->storefront?->url(),
                'created_at' => $a->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/agencies', [
            'agencies' => $agencies,
            'filter' => is_string($filter) ? $filter : null,
            'counts' => ['licence' => Agency::query()->where('is_sandbox', false)->whereNull('licence_verified_at')->count()],
        ]);
    }

    public function verifyLicence(Request $request, Agency $agency, LicenceVerification $verification): RedirectResponse
    {
        $verification->verify($agency, $this->user($request));

        return back()->with('status', 'licence-verified');
    }

    public function unverifyLicence(Request $request, Agency $agency, LicenceVerification $verification): RedirectResponse
    {
        $verification->revoke($agency, $this->user($request));

        return back()->with('status', 'licence-unverified');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
