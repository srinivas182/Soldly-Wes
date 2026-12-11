<?php

namespace App\Domain\Network;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Subscriptions\PlanLimits;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Billing\Stripe\StripeException;
use App\Domain\Brand\AgentBranding;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\Models\MembershipType;
use App\Domain\Network\Models\Network;
use App\Domain\Network\Models\NetworkLicensee;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Notifications\NetworkNotice;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Independent agents in a network (Sprint 18.1): apply, licence check, approval, signing the
 * membership agreement, paying their own monthly fee by Stripe on the network's account, pausing
 * when a licence or payment lapses, and leaving.
 */
class NetworkMembers
{
    public function __construct(
        private readonly LicenceRules $rules,
        private readonly StripeClient $stripe,
        private readonly PlanLimits $limits,
        private readonly AuditLogger $audit,
    ) {}

    public function network(Agency $agency): Network
    {
        return Network::query()->firstOrCreate(['agency_id' => $agency->id]);
    }

    /** Network mode is part of the Network plan. */
    public function available(Agency $agency): bool
    {
        return $this->limits->onPlan($agency, ['network']);
    }

    /** The network, if this agency runs one. */
    public function enabledFor(?int $agencyId): ?Network
    {
        return $agencyId === null ? null : Network::query()->where('agency_id', $agencyId)->where('enabled', true)->first();
    }

    /**
     * An application from the "Join our network" page.
     *
     * @param  array<string, mixed>  $data
     */
    public function apply(Network $network, array $data): NetworkMember
    {
        $type = MembershipType::query()->where('agency_id', $network->agency_id)->where('active', true)->find((int) $data['membership_type_id']);
        if ($type === null) {
            throw ValidationException::withMessages(['membership_type_id' => 'Choose a membership type.']);
        }
        $email = Str::lower(trim((string) $data['email']));
        if (NetworkMember::query()->where('agency_id', $network->agency_id)->where('email', $email)->whereIn('status', ['applied', 'approved', 'active', 'paused'])->exists()) {
            throw ValidationException::withMessages(['email' => 'There\'s already an application or membership for this email. The network will be in touch.']);
        }

        $member = NetworkMember::query()->create([
            'agency_id' => $network->agency_id, 'membership_type_id' => $type->id, 'status' => 'applied', 'name' => trim((string) $data['name']), 'email' => $email,
            'mobile' => $data['mobile'] ?? null, 'state' => $data['state'], 'licence_basis' => $data['licence_basis'], 'licence_kind' => $data['licence_kind'],
            'licence_number' => trim((string) $data['licence_number']), 'licence_expires_at' => $data['licence_expires_at'],
            'employment' => $data['licence_basis'] === 'registered' ? 'employee' : 'contractor', 'other_agency' => filled($data['other_agency'] ?? null) ? trim((string) $data['other_agency']) : null,
            'abn' => filled($data['abn'] ?? null) ? preg_replace('/\D/', '', (string) $data['abn']) : null, 'pi_insurer' => $data['pi_insurer'] ?? null,
            'pi_expires_at' => $data['pi_expires_at'] ?? null, 'applied_at' => now(),
        ]);
        // Who brought them in (Sprint 18.3): the member whose referral link they followed.
        if (filled($data['ref'] ?? null)) {
            $sponsor = NetworkMember::query()->where('agency_id', $network->agency_id)->where('referral_code', Str::lower((string) $data['ref']))->where('status', 'active')->first();
            $member->forceFill(['sponsor_member_id' => $sponsor?->id])->save();
        }
        $this->audit->log('network.applied', $network->agency, [], ['member' => $member->id, 'email' => $email]);
        app(NetworkAdmin::class)->prospectProgress($network->agency_id, $email, 'applied'); // recruiting pipeline (Sprint 18.6)
        Notification::send($network->agency->principals(), new NetworkNotice('applied', 'New network application: '.$member->name, [
            "{$member->name} has applied to join as a {$type->name}.",
            'Check their licence on the '.(LicenceRules::states($network->agency_id)[$member->state]['regulator'] ?? 'state').' public register, then approve or decline.',
        ], 'Review the application', url('/agency/network')));

        return $member;
    }

    /** The network records that it checked the licence on the state's public register. */
    public function recordCheck(NetworkMember $member, User $by, ?string $note): void
    {
        $member->forceFill(['licence_checked_at' => now(), 'licence_checked_by' => $by->id, 'licence_check_note' => filled($note) ? Str::limit(trim((string) $note), 500, '') : null])->save();
        $this->audit->log('network.licence_checked', $member->agency, [], ['member' => $member->id, 'licence' => $member->licence_number, 'expires' => $member->licence_expires_at->toDateString()], $by);
        if ($member->status === 'paused' && $member->paused_reason === 'licence' && $member->licence_expires_at->endOfDay()->isFuture()) {
            $this->resume($member, $by);
        }
    }

    /**
     * Approve an application: the agent gets a link to sign the agreement and pay.
     *
     * @throws ValidationException
     */
    public function approve(NetworkMember $member, User $by): string
    {
        abort_unless($member->status === 'applied', 422, 'This application has already been decided.');
        if ($member->licence_checked_at === null) {
            throw ValidationException::withMessages(['licence' => 'Check the licence on the public register and record it before approving.']);
        }
        $problems = $this->rules->problems($member);
        if ($problems !== []) {
            throw ValidationException::withMessages(['licence' => $problems[0]]);
        }

        $token = Str::random(48);
        $supervisor = $member->licence_basis === 'registered'
            ? NetworkLicensee::query()->where('agency_id', $member->agency_id)->where('state', $member->state)->value('user_id') : null;
        $member->forceFill(['status' => 'approved', 'approved_at' => now(), 'decided_by' => $by->id, 'token_hash' => hash('sha256', $token), 'supervisor_user_id' => $supervisor])->save();
        $this->audit->log('network.approved', $member->agency, [], ['member' => $member->id], $by);
        $fee = $member->type->monthly_fee_cents;
        Notification::route('mail', $member->email)->notify(new NetworkNotice('approved', 'You\'re approved to join '.$member->agency->name, [
            "Hi {$member->name}, {$member->agency->name} has approved your application to join as a {$member->type->name}.",
            'To finish joining, sign the membership agreement'.($fee > 0 ? ' and add a card for your monthly fee of '.self::money($fee).'.' : '.'),
            'The link works for '.(int) config('network.join_link_days', 14).' days.',
        ], 'Finish joining', url('/network/join/'.$token)));

        return $token;
    }

    public function decline(NetworkMember $member, User $by, ?string $note): void
    {
        abort_unless(in_array($member->status, ['applied', 'approved'], true), 422, 'This application has already been decided.');
        $member->forceFill(['status' => 'declined', 'decided_by' => $by->id, 'decision_note' => filled($note) ? Str::limit(trim((string) $note), 500, '') : null, 'token_hash' => null])->save();
        $this->audit->log('network.declined', $member->agency, [], ['member' => $member->id], $by);
        Notification::route('mail', $member->email)->notify(new NetworkNotice('declined', 'Your application to '.$member->agency->name, array_filter([
            "Hi {$member->name}, {$member->agency->name} isn't able to accept your application at the moment.",
            filled($note) ? 'Their note: '.$note : null,
        ])));
    }

    /** An approved member, from their "finish joining" link. */
    public function findByToken(string $token): ?NetworkMember
    {
        $member = NetworkMember::query()->where('token_hash', hash('sha256', $token))->with(['agency', 'type'])->first();
        if ($member === null || ! in_array($member->status, ['approved', 'active'], true)) {
            return null;
        }
        if ($member->status === 'approved' && ($member->approved_at === null || $member->approved_at->lt(now()->subDays((int) config('network.join_link_days', 14))))) {
            return null;
        }

        return $member;
    }

    /** The agent signs the agreement by typing their full name (an electronic signature). */
    public function sign(NetworkMember $member, User $user, string $name, string $ip): void
    {
        abort_unless($member->status === 'approved', 422);
        if (Str::lower($user->email) !== $member->email) {
            throw ValidationException::withMessages(['name' => "Sign in as {$member->email} to finish joining: that's the email the network approved."]);
        }
        if (Str::lower(trim(preg_replace('/\s+/', ' ', $name) ?? '')) !== Str::lower(trim(preg_replace('/\s+/', ' ', $member->name) ?? '')) && Str::lower(trim($name)) !== Str::lower(trim($user->name))) {
            throw ValidationException::withMessages(['name' => 'Type your full name as it appears on your application.']);
        }
        $network = $this->network($member->agency);
        $member->forceFill([
            'user_id' => $user->id, 'agreement_version' => $network->agreement_version, 'agreement_signed_name' => trim($name), 'agreement_signed_at' => now(),
            'agreement_ip' => $ip, 'agreement_hash' => hash('sha256', $network->agreement_title."\n".$network->agreementText()),
        ])->save();
        $this->audit->log('network.agreement_signed', $member->agency, [], ['member' => $member->id, 'version' => $network->agreement_version, 'hash' => $member->agreement_hash], $user);
        $user->notify(new NetworkNotice('agreement', 'Your signed agreement with '.$member->agency->name, [
            "You signed \"{$network->agreement_title}\" (version {$network->agreement_version}) as {$member->agreement_signed_name} on ".now()->timezone('Australia/Sydney')->format('j F Y \a\t g:ia').' (Sydney time). Here is a copy.',
            ...array_values(array_filter(array_map('trim', preg_split('/\n\s*\n|\n(?=\d+\.)/', $network->agreementText()) ?: []))),
        ]));

        if ($member->type->monthly_fee_cents === 0) {
            $this->activate($member);
        }
    }

    /**
     * Stripe Checkout for the monthly fee, on the network's own Stripe account (SoldSolo's platform fee
     * is taken as an application fee).
     *
     * @throws ValidationException
     */
    public function checkoutUrl(NetworkMember $member, string $successUrl, string $cancelUrl): string
    {
        abort_unless($member->status === 'approved' && $member->agreement_signed_at !== null, 422);
        $account = $this->connectedAccount($member->agency);
        if ($account === null) {
            throw ValidationException::withMessages(['payment' => 'The network hasn\'t finished setting up card payments yet. We\'ve let them know.']);
        }
        $type = $member->type;
        $params = [
            'mode' => 'subscription',
            'customer_email' => $member->email,
            'client_reference_id' => 'network-member-'.$member->id,
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => 'aud', 'unit_amount' => $type->monthly_fee_cents, 'recurring' => ['interval' => 'month'],
                'product_data' => ['name' => $member->agency->name.': '.$type->name.' membership'],
            ]]],
            'subscription_data' => array_filter([
                'application_fee_percent' => (float) config('network.platform_fee_percent', 10),
                'trial_period_days' => $type->trial_days > 0 ? $type->trial_days : null,
                'metadata' => ['network_member_id' => (string) $member->id, 'agency_id' => (string) $member->agency_id],
            ], fn ($v) => $v !== null),
            'metadata' => ['network_member_id' => (string) $member->id],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ];
        $session = $this->stripe->post('/v1/checkout/sessions', $params, $account, 'soldly-network-'.$member->id.'-'.$member->agreement_signed_at->timestamp);
        $member->forceFill(['stripe_session_id' => (string) $session['id']])->save();

        return (string) $session['url'];
    }

    /** Back from Checkout: confirm with Stripe straight away rather than waiting for the webhook. */
    public function confirmCheckout(NetworkMember $member): void
    {
        $account = $this->connectedAccount($member->agency);
        if ($member->status !== 'approved' || $member->stripe_session_id === null || $account === null) {
            return;
        }
        $session = $this->stripe->get('/v1/checkout/sessions/'.$member->stripe_session_id, [], $account);
        $this->checkoutCompleted($session);
    }

    /** @param  array<string, mixed>  $session */
    public function checkoutCompleted(array $session): void
    {
        $id = $session['metadata']['network_member_id'] ?? null;
        $member = NetworkMember::query()->where('stripe_session_id', (string) ($session['id'] ?? ''))->first()
            ?? (is_numeric($id) ? NetworkMember::query()->find((int) $id) : null);
        if ($member === null || ($session['mode'] ?? null) !== 'subscription' || ($session['status'] ?? null) !== 'complete' || $member->status !== 'approved') {
            return;
        }
        $member->forceFill([
            'stripe_subscription_id' => is_string($session['subscription'] ?? null) ? $session['subscription'] : null,
            'stripe_customer_id' => is_string($session['customer'] ?? null) ? $session['customer'] : null,
            'subscription_status' => 'active',
        ])->save();
        $this->activate($member);
    }

    /**
     * customer.subscription.* on a network's Stripe account.
     *
     * @param  array<string, mixed>  $subscription
     */
    public function subscriptionChanged(array $subscription): void
    {
        $id = $subscription['metadata']['network_member_id'] ?? null;
        $member = NetworkMember::query()->where('stripe_subscription_id', (string) ($subscription['id'] ?? ''))->first()
            ?? (is_numeric($id) ? NetworkMember::query()->find((int) $id) : null);
        if ($member === null || in_array($member->status, ['left', 'declined'], true)) {
            return;
        }
        $status = (string) ($subscription['status'] ?? '');
        $member->forceFill(['subscription_status' => $status, 'stripe_subscription_id' => $member->stripe_subscription_id ?? ($subscription['id'] ?? null)])->save();

        if (in_array($status, ['unpaid', 'canceled', 'incomplete_expired', 'paused'], true) && $member->status === 'active') {
            $this->pause($member, 'payment');
        } elseif (in_array($status, ['active', 'trialing'], true) && $member->status === 'paused' && $member->paused_reason === 'payment') {
            $this->resume($member);
        }
    }

    /**
     * invoice.payment_failed on a network's Stripe account: tell the agent, Stripe retries.
     *
     * @param  array<string, mixed>  $invoice
     */
    public function paymentFailed(array $invoice): void
    {
        $sub = $invoice['subscription'] ?? ($invoice['parent']['subscription_details']['subscription'] ?? null);
        $member = is_string($sub) ? NetworkMember::query()->where('stripe_subscription_id', $sub)->first() : null;
        if ($member === null || $member->status !== 'active') {
            return;
        }
        $member->user?->notify(new NetworkNotice('payment_failed', 'Your network fee didn\'t go through', [
            "We couldn't take this month's fee for your {$member->agency->name} membership.",
            'Stripe will try again over the next few days. Please check your card, or your listings will be paused.',
        ], 'Your membership', url('/agent/network')));
    }

    /** Finish joining: they're now an agent in the network's team. */
    public function activate(NetworkMember $member): void
    {
        $user = $member->user;
        abort_if($user === null, 422);
        DB::transaction(function () use ($member, $user): void {
            $membership = AgencyMembership::query()->firstOrNew(['agency_id' => $member->agency_id, 'user_id' => $user->id]);
            if (! $membership->exists || $membership->status !== MembershipStatus::Active) {
                $membership->forceFill(['role' => $membership->exists ? $membership->role : AgencyRole::Agent,
                    'status' => MembershipStatus::Active, 'joined_at' => now()])->save();
            }
            app(AgentBranding::class)->profile($member->agency, $user)->forceFill([
                'licence_number' => $member->licence_number, 'licence_state' => $member->state, 'licence_expires_at' => $member->licence_expires_at,
                'phone' => $member->mobile,
            ])->save();
            app(AgentSites::class)->ensure($member->agency_id, $user); // their own page (Sprint 18.2)
            $member->forceFill(['status' => 'active', 'joined_at' => $member->joined_at ?? now(), 'token_hash' => null, 'paused_reason' => null, 'paused_at' => null])->save();
        });
        $this->audit->log('network.joined', $member->agency, [], ['member' => $member->id], $user);
        app(NetworkAdmin::class)->prospectProgress($member->agency_id, $member->email, 'joined'); // Sprint 18.6
        app(NetworkAdmin::class)->assignImported($member); // listings from the network's old system follow them (Sprint 18.6)
        $user->notify(new NetworkNotice('joined', 'Welcome to '.$member->agency->name, [
            "You're now a {$member->type->name} of {$member->agency->name}.",
            $member->type->can_list ? 'You can add listings, and your enquiries, inbox and pipeline are ready.' : 'You can refer buyers, sellers and agents to the network.',
        ], 'Open My day', url('/agent')));
        Notification::send($member->agency->principals(), new NetworkNotice('member_joined', $member->name.' has joined the network', [
            "{$member->name} finished joining as a {$member->type->name}.",
        ], 'See your network', url('/agency/network')));
    }

    public function pause(NetworkMember $member, string $reason, ?User $by = null): void
    {
        if (! in_array($member->status, ['active', 'paused'], true)) {
            return;
        }
        $member->forceFill(['status' => 'paused', 'paused_reason' => $reason, 'paused_at' => now()])->save();
        $this->audit->log('network.paused', $member->agency, [], ['member' => $member->id, 'reason' => $reason], $by);
        $why = match ($reason) {
            'licence' => 'your licence or registration has expired. Send the network your renewed details to carry on.',
            'payment' => 'your monthly fee is overdue. Update your card to carry on.',
            default => 'the network has paused it. Contact them for details.',
        };
        $member->user?->notify(new NetworkNotice('paused', 'Your network membership is paused', [
            "Your {$member->agency->name} membership is paused because {$why}",
            'While it\'s paused you can\'t put listings on the market. Listings already on the market stay there.',
        ], 'Your membership', url('/agent/network')));
    }

    public function resume(NetworkMember $member, ?User $by = null): void
    {
        if ($member->status !== 'paused') {
            return;
        }
        if ($member->licence_expires_at->endOfDay()->isPast()) {
            throw ValidationException::withMessages(['member' => 'Their licence has expired. Record the renewed licence first.']);
        }
        $member->forceFill(['status' => 'active', 'paused_reason' => null, 'paused_at' => null])->save();
        $this->audit->log('network.resumed', $member->agency, [], ['member' => $member->id], $by);
        $member->user?->notify(new NetworkNotice('resumed', 'Your network membership is active again', ["Your {$member->agency->name} membership is active again."], 'Open My day', url('/agent')));
    }

    /** The agent or the network ends the membership: the monthly fee stops and they leave the team. */
    public function end(NetworkMember $member, User $by, ?string $note = null): void
    {
        abort_unless(in_array($member->status, ['active', 'paused', 'approved'], true), 422);
        $account = $this->connectedAccount($member->agency);
        if ($member->stripe_subscription_id !== null && $account !== null) {
            try {
                $this->stripe->delete('/v1/subscriptions/'.$member->stripe_subscription_id, [], $account);
            } catch (StripeException $e) {
                Log::warning('Network fee not cancelled in Stripe', ['member' => $member->id, 'error' => $e->getMessage()]);
            }
        }
        DB::transaction(function () use ($member, $note): void {
            if ($member->user_id !== null) {
                AgencyMembership::query()->where('agency_id', $member->agency_id)->where('user_id', $member->user_id)->where('role', AgencyRole::Agent->value)
                    ->update(['status' => MembershipStatus::Removed->value]);
                AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $member->agency_id)->where('user_id', $member->user_id)->update(['show_on_storefront' => false]);
            }
            $member->forceFill(['status' => 'left', 'left_at' => now(), 'token_hash' => null, 'subscription_status' => $member->stripe_subscription_id !== null ? 'canceled' : null,
                'decision_note' => filled($note) ? Str::limit(trim((string) $note), 500, '') : $member->decision_note])->save();
        });
        $this->audit->log('network.left', $member->agency, [], ['member' => $member->id, 'by' => $by->id === $member->user_id ? 'agent' : 'network'], $by);
        $lines = ["{$member->name}'s membership of {$member->agency->name} has ended and the monthly fee has stopped."];
        if ($by->id !== $member->user_id) {
            Notification::route('mail', $member->email)->notify(new NetworkNotice('ended', 'Your network membership has ended', $lines));
        } else {
            Notification::send($member->agency->principals(), new NetworkNotice('ended', $member->name.' has left the network', $lines, 'See your network', url('/agency/network')));
        }
    }

    /** The agent sends renewed licence details; the network checks them on the register again. */
    public function updateLicence(NetworkMember $member, string $number, string $expires, User $by): void
    {
        $member->forceFill(['licence_number' => trim($number), 'licence_expires_at' => $expires, 'licence_checked_at' => null, 'licence_checked_by' => null, 'licence_reminded_days' => null])->save();
        if ($member->user_id !== null) {
            AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $member->agency_id)->where('user_id', $member->user_id)
                ->update(['licence_number' => trim($number), 'licence_expires_at' => $expires]);
        }
        $this->audit->log('network.licence_updated', $member->agency, [], ['member' => $member->id, 'expires' => $expires], $by);
        Notification::send($member->agency->principals(), new NetworkNotice('licence_updated', $member->name.' sent renewed licence details', [
            "Check {$member->name}'s licence {$member->licence_number} on the public register and record it.",
        ], 'Check the licence', url('/agency/network')));
    }

    /** Daily: licence reminders at 60, 30 and 7 days, and pausing when a licence has expired. Returns how many were paused. */
    public function remindLicences(): int
    {
        $paused = 0;
        /** @var list<int> $days */
        $days = (array) config('network.licence_reminders', [60, 30, 7]);
        rsort($days);
        NetworkMember::query()->whereIn('status', NetworkMember::CURRENT)->with(['agency', 'user'])->chunkById(200, function ($members) use ($days, &$paused): void {
            foreach ($members as $member) {
                /** @var NetworkMember $member */
                $left = (int) now()->startOfDay()->diffInDays($member->licence_expires_at->copy()->startOfDay(), false);
                if ($left < 0) {
                    if ($member->status === 'active') {
                        $this->pause($member, 'licence');
                        $paused++;
                    }

                    continue;
                }
                $this->remindInsurance($member);
                $due = collect($days)->filter(fn (int $d) => $left <= $d)->min();
                if ($due === null || ($member->licence_reminded_days !== null && $member->licence_reminded_days <= $due)) {
                    continue;
                }
                $member->forceFill(['licence_reminded_days' => $due])->save();
                $line = "{$member->name}'s licence {$member->licence_number} expires on {$member->licence_expires_at->format('j F Y')}, in {$left} ".($left === 1 ? 'day' : 'days').'.';
                $member->user?->notify(new NetworkNotice('licence_expiring', 'Your licence expires soon', [$line, 'Renew it and send the new details to the network, so your listings aren\'t paused.'], 'Update your licence', url('/agent/network')));
                Notification::send($member->agency->principals(), new NetworkNotice('licence_expiring', 'Licence expiring: '.$member->name, [$line]));
            }
        });

        return $paused;
    }

    /** Professional indemnity insurance: reminders 30 and 7 days before it runs out (Sprint 18.6). */
    private function remindInsurance(NetworkMember $member): void
    {
        $expires = $member->pi_expires_at;
        if ($expires === null) {
            return;
        }
        $left = (int) now()->startOfDay()->diffInDays($expires->copy()->startOfDay(), false);
        $due = collect([30, 7])->filter(fn (int $d) => $left >= 0 && $left <= $d)->min();
        if ($due === null || ($member->pi_reminded_days !== null && $member->pi_reminded_days <= $due)) {
            return;
        }
        $member->forceFill(['pi_reminded_days' => $due])->save();
        $line = "{$member->name}'s professional indemnity insurance with {$member->pi_insurer} ends on {$expires->format('j F Y')}.";
        $member->user?->notify(new NetworkNotice('insurance_expiring', 'Your insurance ends soon', [$line, 'Renew it and send the network the new certificate.']));
        Notification::send($member->agency->principals(), new NetworkNotice('insurance_expiring', 'Insurance ending: '.$member->name, [$line]));
    }

    /**
     * Paused members, and referral-only members, can't put listings on the market.
     *
     * @throws ValidationException
     */
    public function assertCanPublish(Listing $listing): void
    {
        if ($listing->agency_id === null || $listing->lead_agent_id === null || $this->enabledFor($listing->agency_id) === null) {
            return;
        }
        $member = NetworkMember::query()->with('type')->where('agency_id', $listing->agency_id)->where('user_id', $listing->lead_agent_id)
            ->whereIn('status', NetworkMember::CURRENT)->latest('id')->first();
        if ($member !== null && ! $member->canPublish()) {
            throw ValidationException::withMessages(['listing' => $member->type->can_list
                ? "{$member->name}'s network membership is paused ({$member->statusLabel()}), so this listing can't go on the market yet."
                : "{$member->name} is a {$member->type->name}, which is for referrals only. Choose another lead agent."]);
        }
    }

    public function memberFor(User $user, int $agencyId): ?NetworkMember
    {
        return NetworkMember::query()->with(['type', 'agency', 'supervisor'])->where('agency_id', $agencyId)->where('user_id', $user->id)
            ->whereIn('status', [...NetworkMember::CURRENT, 'approved'])->latest('id')->first();
    }

    /** The network's Stripe account, once it can take card payments. */
    public function connectedAccount(Agency $agency): ?string
    {
        $account = $agency->storefront?->paymentAccount;

        return $account !== null && $account->status === 'active' && $account->charges_enabled ? $account->stripe_account_id : null;
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2).' a month';
    }
}
