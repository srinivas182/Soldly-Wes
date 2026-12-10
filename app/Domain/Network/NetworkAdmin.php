<?php

namespace App\Domain\Network;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Contact\Models\Contact;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Import\ListingImport;
use App\Domain\Listing\Import\ListingImportItem;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Models\Prospect;
use App\Domain\Network\Models\Referral;
use App\Domain\Network\Notifications\NetworkNotice;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Running a network (Sprint 18.6): recruiting, onboarding, compliance, performance, fees,
 * offboarding with the agent's work moved to someone else, and listings imported from the
 * network's old system (Mantis and others) following each agent when they join.
 */
class NetworkAdmin
{
    public function __construct(private readonly NetworkMembers $members, private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data */
    public function saveProspect(Agency $agency, array $data, User $by, ?Prospect $prospect = null): Prospect
    {
        $prospect ??= new Prospect(['agency_id' => $agency->id, 'owner_user_id' => $by->id]);
        $prospect->fill([
            'name' => trim((string) $data['name']), 'email' => filled($data['email'] ?? null) ? Str::lower(trim((string) $data['email'])) : null, 'phone' => $data['phone'] ?? null,
            'state' => $data['state'] ?? null, 'current_agency' => $data['current_agency'] ?? null, 'source' => $data['source'] ?? 'other', 'stage' => $data['stage'] ?? $prospect->stage ?? 'lead',
            'notes' => $data['notes'] ?? null, 'next_action_at' => $data['next_action_at'] ?? null,
        ])->save();
        $this->audit->log('network.prospect_saved', $agency, [], ['prospect' => $prospect->id, 'stage' => $prospect->stage], $by);

        return $prospect;
    }

    /** Email the prospect the join page, crediting their sponsor if they have one. */
    public function invite(Prospect $prospect, User $by): void
    {
        if ($prospect->email === null) {
            throw ValidationException::withMessages(['email' => 'Add their email first.']);
        }
        $agency = Agency::query()->findOrFail($prospect->agency_id);
        $url = $agency->storefront?->url('/join-our-network'.($prospect->sponsor !== null ? '?ref='.$prospect->sponsor->code() : ''));
        abort_if($url === null, 422, 'The network needs a storefront for its join page.');
        Notification::route('mail', $prospect->email)->notify(new NetworkNotice('prospect_invited', 'An invitation to join '.$agency->name, [
            "Hi {$prospect->name}, {$agency->name} would like you to join its network of independent agents.",
            'See what membership includes, what it costs and how to apply.',
        ], 'See how to join', $url));
        $prospect->forceFill(['stage' => in_array($prospect->stage, ['lead', 'talking', 'invited'], true) ? 'invited' : $prospect->stage, 'invited_at' => now()])->save();
        $this->audit->log('network.prospect_invited', $agency, [], ['prospect' => $prospect->id], $by);
    }

    /** Agents in an import file who aren't in the network yet become prospects, and are invited. Returns how many. */
    public function inviteFromImport(ListingImport $import, User $by): int
    {
        $agency = Agency::query()->findOrFail($import->agency_id);
        $count = 0;
        foreach ((array) ($import->preview['agents'] ?? []) as $agent) {
            $email = $agent['email'] ?? null;
            if ($email === null || ($agent['match'] ?? null) !== null || Prospect::query()->where('agency_id', $agency->id)->where('email', $email)->exists()
                || NetworkMember::query()->where('agency_id', $agency->id)->where('email', $email)->whereNotIn('status', ['declined', 'left'])->exists()) {
                continue;
            }
            $this->invite($this->saveProspect($agency, ['name' => (string) $agent['name'], 'email' => $email, 'source' => 'import', 'stage' => 'lead',
                'notes' => 'From the import of '.$import->source_name.'.'], $by), $by);
            $count++;
        }

        return $count;
    }

    /** Applying and joining move a prospect along by themselves. */
    public function prospectProgress(int $agencyId, string $email, string $stage): void
    {
        Prospect::query()->where('agency_id', $agencyId)->where('email', Str::lower($email))->whereNotIn('stage', ['joined', 'lost'])->update(['stage' => $stage]);
    }

    /** Listings imported from the network's old system follow their agent when they join. Returns how many. */
    public function assignImported(NetworkMember $member): int
    {
        if ($member->user_id === null) {
            return 0;
        }
        $ids = ListingImportItem::query()->where('agent_key', $member->email)
            ->whereIn('listing_import_id', ListingImport::query()->where('agency_id', $member->agency_id)->select('id'))->pluck('listing_id');
        $count = Listing::acrossAgencies()->where('agency_id', $member->agency_id)->whereIn('id', $ids)->whereNull('lead_agent_id')->update(['lead_agent_id' => $member->user_id]);
        if ($count > 0) {
            $member->user?->notify(new NetworkNotice('imported_listings', "{$count} of your listings are ready", [
                "{$count} listings from {$member->agency->name}'s old system are now yours, as drafts. Check them and submit them when you're ready.",
            ], 'Your listings', url('/agent/listings')));
        }

        return $count;
    }

    /**
     * What's still to do after joining.
     *
     * @return list<array{key: string, label: string, done: bool, by: string}>
     */
    public function onboarding(NetworkMember $member): array
    {
        $site = $member->user_id !== null ? AgentSite::query()->where('agency_id', $member->agency_id)->where('user_id', $member->user_id)->first() : null;

        return [
            ['key' => 'agreement', 'label' => 'Agreement signed', 'done' => $member->agreement_signed_at !== null, 'by' => 'agent'],
            ['key' => 'licence', 'label' => 'Licence checked on the register', 'done' => $member->licence_checked_at !== null, 'by' => 'network'],
            ['key' => 'insurance', 'label' => 'Professional indemnity insurance recorded', 'done' => $member->pi_insurer !== null && $member->pi_expires_at !== null && $member->pi_expires_at->isFuture(), 'by' => 'agent'],
            ['key' => 'payment', 'label' => 'Monthly fee set up', 'done' => $member->type->monthly_fee_cents === 0 || in_array($member->subscription_status, ['active', 'trialing'], true), 'by' => 'agent'],
            ['key' => 'training', 'label' => 'Induction training done', 'done' => $member->training_completed_at !== null, 'by' => 'network'],
            ['key' => 'website', 'label' => 'Website written', 'done' => $site !== null && filled($site->headline) && filled($site->bio), 'by' => 'agent'],
        ];
    }

    /**
     * Licences, insurance, CPD and supervision for every current member.
     *
     * @return list<array<string, mixed>>
     */
    public function compliance(int $agencyId): array
    {
        $fy = (int) now('Australia/Sydney')->subMonths(6)->year; // financial year starting 1 July
        $target = (float) config('network.cpd_points_target', 12);

        return array_values(NetworkMember::query()->with(['type', 'supervisor'])->where('agency_id', $agencyId)->whereIn('status', NetworkMember::CURRENT)->orderBy('name')->get()
            ->map(function (NetworkMember $m) use ($fy, $target) {
                $licenceDays = (int) now()->startOfDay()->diffInDays($m->licence_expires_at->copy()->startOfDay(), false);
                $piDays = $m->pi_expires_at !== null ? (int) now()->startOfDay()->diffInDays($m->pi_expires_at->copy()->startOfDay(), false) : null;
                $cpd = $m->cpd_year === $fy ? (float) $m->cpd_points : 0.0;
                $onboarding = $this->onboarding($m);

                return [
                    'id' => $m->id, 'name' => $m->name, 'status' => $m->status, 'status_label' => $m->statusLabel(), 'state' => $m->state, 'licence' => trim($m->licence_kind.' '.$m->licence_number),
                    'licence_expires_at' => $m->licence_expires_at->toDateString(), 'licence_days' => $licenceDays, 'licence_checked' => $m->licence_checked_at !== null,
                    'pi_insurer' => $m->pi_insurer, 'pi_expires_at' => $m->pi_expires_at?->toDateString(), 'pi_days' => $piDays,
                    'cpd_points' => $cpd, 'cpd_target' => $target, 'basis' => $m->licence_basis, 'supervisor' => $m->supervisor?->name,
                    'onboarding' => $onboarding, 'onboarding_done' => count(array_filter($onboarding, fn (array $i) => $i['done'])),
                    'issues' => array_values(array_filter([
                        $licenceDays < 0 ? 'Licence expired' : ($licenceDays <= 30 ? "Licence expires in {$licenceDays} days" : null),
                        $m->licence_checked_at === null ? 'Licence not checked on the register' : null,
                        $piDays === null ? 'No insurance recorded' : ($piDays < 0 ? 'Insurance expired' : ($piDays <= 30 ? "Insurance expires in {$piDays} days" : null)),
                        $m->licence_basis === 'registered' && $m->supervisor_user_id === null ? 'No supervisor' : null,
                        $cpd < $target ? 'CPD '.rtrim(rtrim(number_format($cpd, 1), '0'), '.').' of '.rtrim(rtrim(number_format($target, 1), '0'), '.').' points' : null,
                    ])),
                ];
            })->all());
    }

    /** CSV of the compliance report, for the regulator or an audit. */
    public function complianceCsv(int $agencyId): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fputcsv($out, ['Agent', 'Status', 'State', 'Licence', 'Licence expires', 'Checked on register', 'Insurer', 'Insurance expires', 'CPD points this year', 'Supervisor', 'Issues']);
        foreach ($this->compliance($agencyId) as $r) {
            fputcsv($out, [$r['name'], $r['status_label'], $r['state'], $r['licence'], $r['licence_expires_at'], $r['licence_checked'] ? 'Yes' : 'No', $r['pi_insurer'] ?? '',
                $r['pi_expires_at'] ?? '', $r['cpd_points'], $r['supervisor'] ?? '', implode('; ', $r['issues'])]);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    public function recordCpd(NetworkMember $member, float $points, User $by): void
    {
        $member->forceFill(['cpd_year' => (int) now('Australia/Sydney')->subMonths(6)->year, 'cpd_points' => round($points, 1)])->save();
        $this->audit->log('network.cpd', $member->agency, [], ['member' => $member->id, 'points' => $points], $by);
    }

    public function training(NetworkMember $member, bool $done, User $by): void
    {
        $member->forceFill(['training_completed_at' => $done ? now() : null])->save();
        $this->audit->log('network.training', $member->agency, [], ['member' => $member->id, 'done' => $done], $by);
    }

    /**
     * Listings, sales, response times, reviews and referrals for each agent, with office totals.
     *
     * @return array{agents: list<array<string, mixed>>, offices: list<array<string, mixed>>}
     */
    public function performance(int $agencyId): array
    {
        $members = NetworkMember::query()->where('agency_id', $agencyId)->whereIn('status', NetworkMember::CURRENT)->whereNotNull('user_id')->orderBy('name')->get();
        $offices = Office::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->pluck('name', 'id');
        $profiles = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->pluck('office_id', 'user_id');
        $since = now()->subYear();
        $median = function (array $values): ?int {
            sort($values);

            return $values === [] ? null : (int) $values[intdiv(count($values), 2)];
        };
        $agents = array_values($members->map(function (NetworkMember $m) use ($agencyId, $since, $median, $offices, $profiles) {
            $listings = Listing::acrossAgencies()->where('agency_id', $agencyId)->where('lead_agent_id', $m->user_id);
            $sold = (clone $listings)->whereIn('status', [ListingStatus::Sold->value, ListingStatus::Leased->value])->where('sold_at', '>=', $since)->get(['listed_at', 'sold_at']);
            $responses = PipelineDeal::query()->where('agency_id', $agencyId)->where('agent_id', $m->user_id)->whereNotNull('first_contacted_at')->where('created_at', '>=', now()->subDays(90))
                ->get(['created_at', 'first_contacted_at'])->map(fn (PipelineDeal $d) => (int) $d->created_at->diffInMinutes($d->first_contacted_at))->all();
            $reviews = SaleReview::query()->where('agency_id', $agencyId)->where('status', 'live')->whereHas('listing', fn ($q) => $q->where('lead_agent_id', $m->user_id));
            $office = $profiles[$m->user_id] ?? null;

            return [
                'id' => $m->id, 'name' => $m->name, 'office' => $office !== null ? ($offices[$office] ?? null) : null, 'status' => $m->status,
                'live' => (clone $listings)->published()->count(),
                'sold' => $sold->count(),
                'median_days' => $median($sold->filter(fn (Listing $l) => $l->listed_at !== null && $l->sold_at !== null)->map(fn (Listing $l) => (int) $l->listed_at?->diffInDays($l->sold_at))->all()),
                'response_minutes' => $median($responses),
                'reviews' => (clone $reviews)->count(), 'rating' => ($avg = (clone $reviews)->avg('rating')) !== null ? round((float) $avg, 1) : null,
                'referrals_given' => Referral::query()->where('referrer_member_id', $m->id)->where('created_at', '>=', $since)->count(),
                'referrals_received' => Referral::query()->where('receiver_user_id', $m->user_id)->where('agency_id', $agencyId)->where('created_at', '>=', $since)->count(),
            ];
        })->all());
        $groups = [];
        foreach ($agents as $a) {
            $groups[(string) ($a['office'] ?? 'No office')][] = $a;
        }
        $byOffice = [];
        foreach ($groups as $name => $g) {
            $byOffice[] = ['office' => (string) $name, 'agents' => count($g), 'live' => array_sum(array_column($g, 'live')), 'sold' => array_sum(array_column($g, 'sold')),
                'reviews' => array_sum(array_column($g, 'reviews'))];
        }

        return ['agents' => $agents, 'offices' => $byOffice];
    }

    /**
     * Membership income and who owes fees.
     *
     * @return array{monthly_cents: int, members_paying: int, overdue: list<array{id: int, name: string, status: string, fee_cents: int}>}
     */
    public function fees(int $agencyId): array
    {
        $current = NetworkMember::query()->with('type')->where('agency_id', $agencyId)->whereIn('status', NetworkMember::CURRENT)->get();
        $paying = $current->filter(fn (NetworkMember $m) => $m->type->monthly_fee_cents > 0 && in_array($m->subscription_status, ['active', 'trialing'], true));

        return [
            'monthly_cents' => (int) $paying->sum(fn (NetworkMember $m) => $m->type->monthly_fee_cents),
            'members_paying' => $paying->count(),
            'overdue' => array_values($current->filter(fn (NetworkMember $m) => in_array($m->subscription_status, ['past_due', 'unpaid', 'incomplete', 'canceled'], true) || $m->paused_reason === 'payment')
                ->map(fn (NetworkMember $m) => ['id' => $m->id, 'name' => $m->name, 'status' => (string) $m->subscription_status, 'fee_cents' => $m->type->monthly_fee_cents])->all()),
        ];
    }

    /**
     * An agent leaves: their listings, open deals, contacts and referrals move to another agent,
     * sellers are told, and the membership ends.
     *
     * @return array{listings: int, deals: int, contacts: int, referrals: int}
     */
    public function offboard(NetworkMember $member, int $toUserId, User $by, ?string $note): array
    {
        abort_if($member->user_id === null || $toUserId === $member->user_id, 422);
        $to = User::query()->findOrFail($toUserId);
        abort_unless($to->agencies()->where('agencies.id', $member->agency_id)->wherePivot('status', 'active')->exists(), 422, 'Choose someone in the network\'s team.');
        $from = (int) $member->user_id;
        $moved = DB::transaction(function () use ($member, $from, $toUserId): array {
            $listings = Listing::acrossAgencies()->where('agency_id', $member->agency_id)->where('lead_agent_id', $from)
                ->whereNotIn('status', [ListingStatus::Sold->value, ListingStatus::Leased->value, ListingStatus::Archived->value])->get();
            Listing::acrossAgencies()->whereIn('id', $listings->pluck('id'))->update(['lead_agent_id' => $toUserId]);

            return [
                'listing_models' => $listings,
                'listings' => $listings->count(),
                'deals' => PipelineDeal::query()->where('agency_id', $member->agency_id)->where('agent_id', $from)->whereNotIn('stage', ['settled', 'lost'])->update(['agent_id' => $toUserId]),
                'contacts' => Contact::query()->withoutGlobalScopes()->where('agency_id', $member->agency_id)->where('owner_user_id', $from)->update(['owner_user_id' => $toUserId]),
                'referrals' => Referral::query()->where('agency_id', $member->agency_id)->where('receiver_user_id', $from)->whereIn('status', ['offered', 'accepted'])->update(['receiver_user_id' => $toUserId]),
            ];
        });
        foreach ($moved['listing_models'] as $listing) {
            /** @var Listing $listing */
            $listing->seller?->notify(new NetworkNotice('agent_changed', 'Your agent has changed', [
                "{$member->name} has left {$member->agency->name}. {$to->name} is now looking after your property at {$listing->displayAddress()}, and will be in touch.",
            ]));
        }
        $counts = ['listings' => $moved['listings'], 'deals' => $moved['deals'], 'contacts' => $moved['contacts'], 'referrals' => $moved['referrals']];
        $to->notify(new NetworkNotice('work_moved', "{$member->name}'s work is now yours", [
            "{$member->name} has left the network. You now look after {$counts['listings']} listings, {$counts['deals']} open deals, {$counts['contacts']} contacts and {$counts['referrals']} referrals.",
        ], 'Open My day', url('/agent')));
        if (in_array($member->status, ['active', 'paused', 'approved'], true)) {
            $this->members->end($member, $by, $note);
        }
        $this->audit->log('network.offboarded', $member->agency, [], ['member' => $member->id, 'to' => $toUserId, ...$counts], $by);

        return $counts;
    }
}
