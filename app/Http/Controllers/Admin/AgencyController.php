<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Onboarding\LicenceVerification;
use App\Domain\Agency\Subscriptions\TrialExtensions;
use App\Domain\Hq\AgencyInsights;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Super admin: agencies, their plans and trials, and licence checks. */
class AgencyController extends Controller
{
    /** The tabs on Agencies (Sprint 59.4). "Needs attention": a failed or paused payment, or a trial ending this week without a card. */
    public const FILTERS = ['all', 'paying', 'trial', 'attention', 'licence', 'left'];

    public function index(Request $request, AgencyInsights $insights): Response
    {
        $asked = $request->query('filter') === 'overdue' ? 'attention' : $request->query('filter'); // older links said "overdue"
        $filter = in_array($asked, self::FILTERS, true) ? (string) $asked : 'all';
        $q = trim((string) $request->query('q', ''));

        $agencies = $this->filtered($filter, $q)
            ->with(['subscription.plan', 'storefront'])
            ->latest()
            ->paginate(25)
            ->withQueryString();
        $health = $insights->health(collect($agencies->items()));
        $agencies->through(fn (Agency $a) => [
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
            'monthly_cents' => $a->subscription?->monthlyCents(),
            'trial_days_left' => $a->subscription?->trialDaysLeft(),
            'trial_ends_at' => $a->subscription?->trial_ends_at?->toIso8601String(),
            'trial_extensions' => $a->subscription !== null ? ($a->subscription->trial_extensions ?? []) : [],
            'has_card' => $a->subscription?->hasCard() ?? false,
            'storefront_url' => $a->storefront?->url(),
            'created_at' => $a->created_at?->toIso8601String(),
            'health' => $health[$a->id] ?? null,
        ]);

        $selected = $request->integer('agency') ?: null;
        $panel = $selected === null ? null : Agency::query()->where('is_sandbox', false)->find($selected);

        return Inertia::render('admin/agencies', [
            'agencies' => $agencies,
            'filter' => $filter,
            'q' => $q,
            'counts' => collect(self::FILTERS)->mapWithKeys(fn (string $f) => [$f => $this->filtered($f, '')->count()])->all(),
            'panel' => $panel === null ? null : $insights->panel($panel),
            'call_below' => AgencyInsights::CALL_BELOW,
        ]);
    }

    /** @return Builder<Agency> */
    private function filtered(string $filter, string $q): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';

        return Agency::query()->where('is_sandbox', false)
            ->when($filter === 'licence', fn (Builder $b) => $b->whereNull('licence_verified_at'))
            ->when($filter === 'trial', fn (Builder $b) => $b->whereHas('subscription', fn (Builder $s) => $s->where('status', SubscriptionStatus::Trialing->value)))
            ->when($filter === 'paying', fn (Builder $b) => $b->whereHas('subscription', fn (Builder $s) => $s->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value])))
            ->when($filter === 'left', fn (Builder $b) => $b->whereHas('subscription', fn (Builder $s) => $s->where('status', SubscriptionStatus::Cancelled->value)))
            ->when($filter === 'attention', fn (Builder $b) => $b->whereHas('subscription', fn (Builder $s) => $s->whereIn('status', [SubscriptionStatus::PastDue->value, SubscriptionStatus::Paused->value])
                ->orWhere(fn (Builder $t) => $t->where('status', SubscriptionStatus::Trialing->value)->where('trial_ends_at', '<=', now()->addDays(7))->whereNull('stripe_subscription_id'))))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(coalesce(legal_name, \'\')) like ?', [$like])
                ->orWhereRaw('lower(coalesce(licence_number, \'\')) like ?', [$like])->orWhereRaw('lower(coalesce(email, \'\')) like ?', [$like])));
    }

    /** Extend one agency's free trial, with the reason it will see (Sprint 34.4). */
    public function extendTrial(Request $request, Agency $agency, TrialExtensions $extensions): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:'.TrialExtensions::MAX_DAYS], 'reason' => ['required', 'string', 'min:5', 'max:300']]);
        $subscription = $agency->subscription;
        abort_if($subscription === null, 404);
        $extensions->extend($subscription, (int) $data['days'], (string) $data['reason'], $this->authUser($request));

        return back()->with('status', $agency->name.'\'s trial now runs to '.$subscription->trial_ends_at?->setTimezone('Australia/Sydney')->format('j M Y').'.');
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
