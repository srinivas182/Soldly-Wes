<?php

namespace App\Domain\Agent;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Calendar\CalendarProviders;
use App\Domain\Agent\Models\CalendarConnection;
use App\Domain\Agent\Models\CalendarEvent;
use App\Domain\Agent\Models\Task;
use App\Domain\Booking\Booking;
use App\Domain\Contact\Workspace\CallList;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Inspection\Notifications\InspectionUpdate;
use App\Domain\Leads\Models\Appraisal;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Mailbox\Mailboxes;
use App\Domain\Messaging\AgentNumbers;
use App\Domain\Sale\Models\Sale;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * "My day" (Sprint 14.4, mockup 04): everything an agent needs this morning on one page.
 */
class MyDay
{
    public function __construct(private readonly Earnings $earnings, private readonly Pipeline $pipeline, private readonly CalendarProviders $calendars) {}

    /** @return array<string, mixed> */
    public function for(User $user, int $agencyId, string $area = 'agent'): array
    {
        $tz = 'Australia/Sydney';
        $start = now($tz)->startOfDay()->utc();
        $end = now($tz)->endOfDay()->utc();

        return [
            'timeline' => $this->timeline($user, $agencyId, $start, $end),
            'tasks' => $this->tasks($user, $agencyId, $area),
            'next_inspection' => $this->nextInspection($user),
            'pipeline' => $this->pipelineSummary($user, $agencyId),
            'listings' => $this->listings($user, $agencyId, $area),
            'earnings' => $this->earnings->forAgent($agencyId, $user->id),
            'calendars' => collect(CalendarProviders::KEYS)->map(function (string $key) use ($user) {
                $c = CalendarConnection::query()->where('user_id', $user->id)->where('provider', $key)->first();

                return ['provider' => $key, 'label' => $this->calendars->for($key)->label(), 'configured' => $this->calendars->for($key)->configured(),
                    'status' => $c?->status, 'email' => $c?->account_email, 'last_synced_at' => $c?->last_synced_at?->toIso8601String(), 'error' => $c?->last_error];
            })->values()->all(),
            'repeats' => Task::REPEATS,
            // Sprint 33.6: the agent's own mailbox and text number.
            'mailbox' => $this->mailbox($user, $agencyId),
            'number' => app(AgentNumbers::class)->for($agencyId, $user->id)?->number,
            // Sprint 33.1: the top of "who to call today".
            'call_list' => $area === 'agent' && ($agency = Agency::query()->find($agencyId)) !== null ? app(CallList::class)->for($user, $agency, 5) : [],
        ];
    }

    /** @return array{providers: list<array{key: string, label: string, configured: bool}>, connected: array{provider: string, email: string|null, status: string, send_from: bool, error: string|null}|null} */
    private function mailbox(User $user, int $agencyId): array
    {
        $mailboxes = app(Mailboxes::class);
        $c = $mailboxes->forUser($agencyId, $user->id);

        return [
            'providers' => array_map(fn (string $k) => ['key' => $k, 'label' => $mailboxes->provider($k)->label(), 'configured' => $mailboxes->provider($k)->configured()], Mailboxes::KEYS),
            'connected' => $c !== null ? ['provider' => $c->provider, 'email' => $c->account_email, 'status' => $c->status, 'send_from' => $c->send_from, 'error' => $c->last_error] : null,
        ];
    }

    /** @return list<array{kind: string, title: string, starts_at: string, ends_at: string|null, where: string|null, href: string|null, phone: string|null}> */
    private function timeline(User $user, int $agencyId, Carbon $start, Carbon $end): array
    {
        $items = [];
        $state = Agency::query()->whereKey($agencyId)->value('licence_state');
        $agencyZone = InspectionTimes::forState(is_string($state) ? $state : null); // appraisals: the agency's own zone
        foreach (Inspection::query()->where('host_user_id', $user->id)->whereNull('cancelled_at')->whereBetween('starts_at', [$start, $end])->get() as $i) {
            $listing = Listing::acrossAgencies()->whereKey($i->listing_id)->first();
            $items[] = ['kind' => $i->type->value === 'private' ? 'Private inspection' : 'Open home', 'title' => $listing?->displayAddress() ?? 'Inspection', 'starts_at' => $i->starts_at->toIso8601String(),
                'ends_at' => $i->ends_at->toIso8601String(), 'where' => $listing?->displayAddress(), 'href' => "/agent/inspections/{$i->id}", 'phone' => null, 'tz' => InspectionTimes::zone($listing)];
        }
        foreach (Appraisal::query()->where('agent_id', $user->id)->whereBetween('starts_at', [$start, $end])->get() as $a) {
            $deal = PipelineDeal::query()->withoutGlobalScopes()->whereKey($a->pipeline_deal_id)->first();
            $items[] = ['kind' => 'Appraisal', 'title' => $deal->name ?? 'Appraisal', 'starts_at' => $a->starts_at->toIso8601String(), 'ends_at' => $a->starts_at->copy()->addMinutes($a->minutes)->toIso8601String(),
                'where' => $a->location, 'href' => $deal !== null ? "/agent/pipeline/{$deal->id}" : null, 'phone' => $deal?->phone, 'tz' => $agencyZone];
        }
        foreach (Listing::acrossAgencies()->where('agency_id', $agencyId)->where('lead_agent_id', $user->id)->whereBetween('auction_at', [$start, $end])->get() as $l) {
            $items[] = ['kind' => 'Auction', 'title' => $l->displayAddress(), 'starts_at' => $l->auction_at?->toIso8601String() ?? $start->toIso8601String(), 'ends_at' => null, 'where' => $l->displayAddress(),
                'href' => "/agent/offers/{$l->public_id}", 'phone' => null, 'tz' => InspectionTimes::zone($l)];
        }
        $mine = Listing::acrossAgencies()->where('agency_id', $agencyId)->where('lead_agent_id', $user->id)->pluck('id');
        foreach (Sale::query()->withoutGlobalScopes()->whereIn('listing_id', $mine)->whereDate('settlement_due_on', now('Australia/Sydney')->toDateString())->whereNull('settled_at')->get() as $s) {
            $l = Listing::acrossAgencies()->whereKey($s->listing_id)->first();
            $items[] = ['kind' => 'Settlement', 'title' => $l?->displayAddress() ?? 'Settlement', 'starts_at' => $start->copy()->addHours(9)->toIso8601String(), 'ends_at' => null, 'where' => null,
                'href' => $l !== null ? "/agent/listings/{$l->public_id}/legal" : null, 'phone' => null];
        }
        foreach (Booking::query()->with('contact')->where('user_id', $user->id)->where('status', 'booked')->whereNull('appraisal_id')->whereBetween('starts_at', [$start, $end])->get() as $b) {
            $items[] = ['kind' => $b->label(), 'title' => $b->contact->displayName(), 'starts_at' => $b->starts_at->toIso8601String(), 'ends_at' => $b->ends_at->toIso8601String(),
                'where' => null, 'href' => "/agent/contacts/{$b->contact_id}", 'phone' => $b->contact->mobile]; // Sprint 33.3
        }
        foreach (CalendarEvent::query()->where('user_id', $user->id)->whereNull('source_type')->where('starts_at', '<', $end)->where('ends_at', '>', $start)->get() as $e) {
            $items[] = ['kind' => 'Your calendar', 'title' => $e->title ?? 'Busy', 'starts_at' => $e->starts_at->toIso8601String(), 'ends_at' => $e->ends_at->toIso8601String(), 'where' => null, 'href' => null, 'phone' => null];
        }
        usort($items, fn ($a, $b) => strcmp($a['starts_at'], $b['starts_at']));

        return $items;
    }

    /** @return array{overdue: list<array<string, mixed>>, today: list<array<string, mixed>>, later: list<array<string, mixed>>} */
    private function tasks(User $user, int $agencyId, string $area): array
    {
        $endOfDay = now('Australia/Sydney')->endOfDay()->utc();
        $startOfDay = now('Australia/Sydney')->startOfDay()->utc();
        $open = Task::query()->where('agency_id', $agencyId)->where('user_id', $user->id)->whereNull('done_at')->orderByRaw('due_at is null')->orderBy('due_at')->limit(60)->get();
        $present = fn (Task $t) => ['id' => $t->id, 'title' => $t->title, 'notes' => $t->notes, 'due_at' => $t->due_at?->toIso8601String(), 'repeat' => $t->repeat, 'source' => $t->source,
            'about' => Tasks::describe($t, $area)];

        return [
            'overdue' => array_values($open->filter(fn (Task $t) => $t->due_at !== null && $t->due_at->lt($startOfDay))->map($present)->all()),
            'today' => array_values($open->filter(fn (Task $t) => $t->due_at !== null && $t->due_at->between($startOfDay, $endOfDay))->map($present)->all()),
            'later' => array_values($open->filter(fn (Task $t) => $t->due_at === null || $t->due_at->gt($endOfDay))->take(15)->map($present)->all()),
        ];
    }

    /**
     * The agent's next open home or private inspection today, with the running-late message buyers
     * would get (the agent sees it before it's sent).
     *
     * @return array<string, mixed>|null
     */
    private function nextInspection(User $user): ?array
    {
        $i = Inspection::query()->where('host_user_id', $user->id)->whereNull('cancelled_at')->where('ends_at', '>', now())
            ->where('starts_at', '<', now('Australia/Sydney')->endOfDay()->utc())->orderBy('starts_at')->first();
        if ($i === null) {
            return null;
        }
        $listing = Listing::acrossAgencies()->whereKey($i->listing_id)->first();
        $booked = $i->bookings()->where('status', 'booked')->count();

        return [
            'id' => $i->id, 'starts_at' => $i->starts_at->toIso8601String(), 'address' => $listing?->displayAddress(), 'booked' => $booked, 'running_late' => $i->running_late_minutes,
            'tz' => InspectionTimes::zone($listing),
            'messages' => collect([10, 15, 20])->mapWithKeys(fn (int $m) => [$m => InspectionUpdate::text('late', InspectionTimes::where($listing), InspectionTimes::label($i), $m)[1]])->all(),
        ];
    }

    /** @return array{stages: list<array{stage: string, label: string, deals: int}>, next_actions: int, href: string} */
    private function pipelineSummary(User $user, int $agencyId): array
    {
        $deals = PipelineDeal::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->where('agent_id', $user->id);
        $stages = [];
        foreach ($this->pipeline->forecast($deals)['stages'] as $s) {
            if ($s['deals'] > 0) {
                $stages[] = ['stage' => $s['stage'], 'label' => $s['label'], 'deals' => $s['deals']];
            }
        }

        return ['stages' => $stages, 'next_actions' => (clone $deals)->whereNotIn('stage', ['lost', 'settled'])->where('next_action_at', '<=', now()->endOfDay())->count(), 'href' => '/agent/pipeline'];
    }

    /** @return list<array{address: string, status: string, days: int|null, enquiries: int, next_inspection: string|null, href: string}> */
    private function listings(User $user, int $agencyId, string $area): array
    {
        return array_values(Listing::acrossAgencies()->where('agency_id', $agencyId)->where('lead_agent_id', $user->id)
            ->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value, ListingStatus::OffMarket->value, ListingStatus::PendingApproval->value])
            ->orderBy('id')->limit(20)->get()->map(fn (Listing $l) => [
                'address' => $l->displayAddress(), 'status' => $l->status->label(), 'days' => $l->listed_at !== null ? (int) $l->listed_at->diffInDays(now()) : null,
                'enquiries' => Enquiry::query()->withoutGlobalScopes()->where('listing_id', $l->id)->where('received_at', '>=', now()->subDays(7))->count(),
                'next_inspection' => Inspection::query()->where('listing_id', $l->id)->whereNull('cancelled_at')->where('starts_at', '>', now())->orderBy('starts_at')->first()?->starts_at->toIso8601String(),
                'tz' => InspectionTimes::zone($l),
                'href' => "/{$area}/listings/{$l->public_id}/edit",
            ])->all());
    }
}
