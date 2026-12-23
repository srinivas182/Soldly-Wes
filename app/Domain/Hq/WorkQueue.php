<?php

namespace App\Domain\Hq;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Ai\Bot\Models\DemoBooking;
use App\Domain\Buyer\Models\BuyerBrief;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Domain\Marketplace\Models\AgencyReview;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Site\Requests\WebsiteChangeRequest;
use App\Domain\Trust\Models\TrustReport;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The HQ work queue (Sprint 59.2): everything waiting for a person at HQ, from every page that used to hold its
 * own list. Each item says what it is, what to do, by when, and where to do it. Nothing is stored here except who
 * an item is assigned to (hq_queue_assignments); the items come straight from the records they are about.
 */
class WorkQueue
{
    /** The tabs on the queue, in order. */
    public const GROUPS = [
        'licences' => 'Licences',
        'enquiries' => 'Enquiries and demos',
        'trust' => 'Reports and reviews',
        'payments' => 'Payments',
        'website' => 'Website requests',
        'apps' => 'Apps and templates',
    ];

    private const LIMIT = 100;

    /** "NSW 12345", or just "NSW-12345" when the number already starts with the state. */
    public static function licence(?string $state, ?string $number): string
    {
        $state = trim((string) $state);
        $number = trim((string) $number);
        if ($number === '') {
            return $state === '' ? '–' : $state.', no number yet';
        }

        return $state === '' || str_starts_with(strtoupper($number), strtoupper($state)) ? $number : $state.' '.$number;
    }

    /**
     * Every item waiting, most urgent first.
     *
     * @return list<array<string, mixed>>
     */
    public function items(): array
    {
        $items = [
            ...$this->licences(),
            ...$this->enquiries(),
            ...$this->demos(),
            ...$this->trust(),
            ...$this->payments(),
            ...$this->website(),
            ...$this->apps(),
        ];
        $assigned = $this->assignments(array_map(fn (array $i): string => (string) $i['key'], $items));
        foreach ($items as &$item) {
            $item['assignee'] = $assigned[(string) $item['key']] ?? null;
        }
        unset($item);
        $rank = ['overdue' => 0, 'today' => 1, 'soon' => 2, 'later' => 3];
        usort($items, fn (array $a, array $b) => [$rank[(string) $a['state']] ?? 3, (string) ($a['due'] ?? '9999')] <=> [$rank[(string) $b['state']] ?? 3, (string) ($b['due'] ?? '9999')]);

        return $items;
    }

    /**
     * How many are waiting in each group, plus the total and how many are overdue. Cheap: counts only.
     *
     * @return array{licences: int, enquiries: int, trust: int, payments: int, website: int, apps: int, total: int}
     */
    public function counts(): array
    {
        $counts = [
            'licences' => Agency::query()->where('is_sandbox', false)->whereNull('licence_verified_at')->count()
                + BuyerBrief::query()->where('posted_as', 'agent')->whereNull('licence_verified_at')->whereIn('status', ['live', 'paused'])->count(),
            'enquiries' => PartnerEnquiry::query()->where('status', EnquiryStatus::New)->count()
                + DemoBooking::query()->where('status', 'booked')->whereBetween('starts_at', [now(), now()->addDays(7)])->count(),
            'trust' => TrustReport::query()->where('status', 'open')->count()
                + SaleReview::query()->where('status', 'live')->whereNotNull('reported_at')->count()
                + HelpTask::query()->where('status', 'disputed')->count()
                + AgencyReview::query()->where('status', 'reported')->count(),
            'payments' => AgencySubscription::query()->whereIn('status', [SubscriptionStatus::PastDue->value, SubscriptionStatus::Paused->value])->count(),
            'website' => WebsiteChangeRequest::query()->whereIn('status', ['requested', 'paid'])->count(),
            'apps' => DeveloperApp::query()->where('review_status', 'pending')->count()
                + MarketingTemplate::query()->where('owner', 'designer')->where('status', 'in_review')->count(),
        ];

        return [...$counts, 'total' => array_sum($counts)];
    }

    /** Give an item to someone at HQ (or take it back with null). */
    public function assign(string $key, ?User $to, User $by): void
    {
        if ($to === null) {
            DB::table('hq_queue_assignments')->where('item_key', $key)->delete();

            return;
        }
        DB::table('hq_queue_assignments')->updateOrInsert(['item_key' => $key], ['user_id' => $to->id, 'assigned_by' => $by->id, 'updated_at' => now(), 'created_at' => now()]);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, array{id: int, name: string}>
     */
    private function assignments(array $keys): array
    {
        if ($keys === [] || ! Schema::hasTable('hq_queue_assignments')) {
            return [];
        }

        return DB::table('hq_queue_assignments')->join('users', 'users.id', '=', 'hq_queue_assignments.user_id')
            ->whereIn('item_key', $keys)->get(['item_key', 'users.id', 'users.name'])
            ->mapWithKeys(fn (object $r) => [(string) $r->item_key => ['id' => (int) $r->id, 'name' => (string) $r->name]])->all();
    }

    /** @return list<array<string, mixed>> */
    private function licences(): array
    {
        $out = [];
        foreach (Agency::query()->where('is_sandbox', false)->whereNull('licence_verified_at')->with('subscription')->oldest('id')->limit(self::LIMIT)->get() as $a) {
            $since = $a->created_at;
            $out[] = $this->item('agency-licence-'.$a->id, 'licences', 'licence', 'Check the licence for '.$a->name,
                self::licence($a->licence_state, $a->licence_number).($a->subscription?->trialDaysLeft() !== null ? ' · trial, '.$a->subscription->trialDaysLeft().' days left' : ''),
                $since, $since?->copy()->addDay(), '/admin/agencies?filter=licence',
                'Look the licence up on the state register, check the name matches, then mark it verified. Their listings can’t go to the portals until you do.',
                [['label' => 'Licence', 'value' => self::licence($a->licence_state, $a->licence_number)], ['label' => 'Legal name', 'value' => $a->legal_name ?? '–'], ['label' => 'ABN', 'value' => $a->abn ?? '–'], ['label' => 'GST', 'value' => $a->gst_registered ? 'Registered' : 'Not registered']],
                $a->id, $a->licence_number ? ['label' => 'Mark licence verified', 'url' => '/admin/agencies/'.$a->id.'/licence'] : null);
        }
        foreach (BuyerBrief::query()->where('posted_as', 'agent')->whereNull('licence_verified_at')->whereIn('status', ['live', 'paused'])->with('user')->oldest('id')->limit(self::LIMIT)->get() as $b) {
            $out[] = $this->item('brief-licence-'.$b->id, 'licences', 'brief_licence', 'Check a buyer’s agent licence', trim("{$b->agent_licence_state} {$b->agent_licence}").' · '.$b->user->email,
                $b->created_at, $b->created_at?->copy()->addDay(), '/admin/trust',
                'Check the buyer’s agent licence on the state register. Their brief goes live when you mark it checked.',
                [['label' => 'Licence', 'value' => trim("{$b->agent_licence_state} {$b->agent_licence}")], ['label' => 'Posted by', 'value' => $b->user->email]],
                null, ['label' => 'Mark licence checked', 'url' => '/admin/trust/briefs/'.$b->id.'/licence']);
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function enquiries(): array
    {
        return array_values(PartnerEnquiry::query()->where('status', EnquiryStatus::New)->oldest('id')->limit(self::LIMIT)->get()->map(fn (PartnerEnquiry $e) => $this->item(
            'enquiry-'.$e->id, 'enquiries', 'enquiry', 'Enquiry: '.($e->agency_name ?: $e->name), trim($e->name.' · '.$e->email.($e->state ? ' · '.$e->state : '')),
            $e->created_at, $e->created_at->copy()->addDay(), '/admin/enquiries',
            'Reply within one business day: offer a demo or answer the question, then mark it contacted on Enquiries.',
            array_values(array_filter([['label' => 'Name', 'value' => $e->name], ['label' => 'Email', 'value' => $e->email], $e->phone ? ['label' => 'Phone', 'value' => $e->phone] : null,
                $e->offices ? ['label' => 'Offices', 'value' => (string) $e->offices] : null, $e->message ? ['label' => 'Message', 'value' => mb_strimwidth($e->message, 0, 300, '…')] : null])),
        ))->all());
    }

    /** @return list<array<string, mixed>> */
    private function demos(): array
    {
        return array_values(DemoBooking::query()->where('status', 'booked')->whereBetween('starts_at', [now(), now()->addDays(7)])->orderBy('starts_at')->limit(self::LIMIT)->get()->map(fn (DemoBooking $d) => $this->item(
            'demo-'.$d->id, 'enquiries', 'demo', 'Demo: '.($d->agency_name ?: $d->name), $d->starts_at->copy()->setTimezone('Australia/Sydney')->format('D j M, g:ia').' Sydney · '.$d->name,
            $d->created_at, $d->starts_at, '/admin/enquiries',
            'Get ready for the demo: look at their website and listings, and join on time. The calendar invite has the link.',
            array_values(array_filter([['label' => 'When', 'value' => $d->starts_at->copy()->setTimezone('Australia/Sydney')->format('l j F, g:ia')], ['label' => 'Name', 'value' => $d->name],
                ['label' => 'Email', 'value' => $d->email], $d->phone ? ['label' => 'Phone', 'value' => $d->phone] : null, $d->notes ? ['label' => 'Notes', 'value' => mb_strimwidth($d->notes, 0, 300, '…')] : null])),
        ))->all());
    }

    /** @return list<array<string, mixed>> */
    private function trust(): array
    {
        $out = [];
        foreach (TrustReport::query()->where('status', 'open')->oldest('id')->limit(self::LIMIT)->get() as $r) {
            $what = $r->kind === 'duplicate_listing' ? 'Possible duplicate listing' : 'Report about a '.str_replace('_', ' ', $r->kind);
            $out[] = $this->item('trust-'.$r->id, 'trust', 'report', $what, trim(($r->evidence['address'] ?? '').' '.($r->reason ? '· '.$r->reason : '')) ?: 'From '.($r->reporter_email ?? 'someone'),
                $r->created_at, $r->created_at->copy()->addDays(2), '/admin/trust',
                $r->kind === 'duplicate_listing' ? 'Compare the listings on Trust and safety. Keep one, or mark them as not a duplicate.' : 'Read the report and the evidence on Trust and safety, then dismiss, warn, pause or remove.',
                array_values(array_filter([$r->details ? ['label' => 'Details', 'value' => mb_strimwidth($r->details, 0, 300, '…')] : null, $r->reporter_email ? ['label' => 'Reported by', 'value' => $r->reporter_email] : null])));
        }
        foreach (SaleReview::query()->where('status', 'live')->whereNotNull('reported_at')->oldest('reported_at')->limit(self::LIMIT)->get() as $r) {
            $out[] = $this->item('sale-review-'.$r->id, 'trust', 'review', 'Reported review', $r->report_reason ?? 'Reported', $r->reported_at, $r->reported_at?->copy()->addDays(2), '/admin/trust',
                'Read the review and the reason. Reviews stay up unless they break the rules; a bad review alone is not a reason to remove it.', []);
        }
        foreach (HelpTask::query()->where('status', 'disputed')->with('agency')->oldest('disputed_at')->limit(self::LIMIT)->get() as $t) {
            $out[] = $this->item('dispute-'.$t->id, 'trust', 'dispute', 'Get Help problem: '.$t->label(), trim(($t->address ?? '').($t->agency ? ' · '.$t->agency->name : '')),
                $t->disputed_at, $t->disputed_at?->copy()->addDays(3), '/admin/trust',
                'Nothing is charged until you settle it. Read both sides on Trust and safety, then charge, part-charge or cancel.',
                $t->dispute_reason ? [['label' => 'Seller says', 'value' => mb_strimwidth($t->dispute_reason, 0, 300, '…')]] : [], $t->agency_id);
        }
        foreach (AgencyReview::query()->where('status', 'reported')->with('agency')->oldest('reported_at')->limit(self::LIMIT)->get() as $r) {
            $out[] = $this->item('agency-review-'.$r->id, 'trust', 'review', 'Reported Get Help review', $r->agency->name ?? '', $r->reported_at, $r->reported_at?->copy()->addDays(2), '/admin/marketplace',
                'Read the review and the agency’s reason on the Get Help marketplace page, then keep it or remove it.',
                $r->report_reason ? [['label' => 'Agency says', 'value' => mb_strimwidth($r->report_reason, 0, 300, '…')]] : [], $r->agency_id);
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function payments(): array
    {
        return array_values(AgencySubscription::query()->whereIn('status', [SubscriptionStatus::PastDue->value, SubscriptionStatus::Paused->value])->with(['agency', 'plan'])->oldest('updated_at')->limit(self::LIMIT)->get()
            ->map(fn (AgencySubscription $s) => $this->item('payment-'.$s->id, 'payments', 'payment', ($s->status === SubscriptionStatus::Paused ? 'Paused: ' : 'Payment failed: ').($s->agency->name ?? 'an agency'),
                ($s->plan->name ?? 'Plan').' · '.$s->status->label(), $s->updated_at, $s->updated_at?->copy()->addDays(3), '/admin/billing',
                'Contact the principal about their card. Stripe tries again by itself; the agency is paused if it keeps failing.',
                [['label' => 'Plan', 'value' => $s->plan->name ?? '–'], ['label' => 'Status', 'value' => $s->status->label()]], $s->agency_id))->all());
    }

    /** @return list<array<string, mixed>> */
    private function website(): array
    {
        return array_values(WebsiteChangeRequest::query()->whereIn('status', ['requested', 'paid'])->with('agency:id,name')->oldest('id')->limit(self::LIMIT)->get()
            ->map(fn (WebsiteChangeRequest $r) => $this->item('website-'.$r->id, 'website', 'website', 'Website change: '.($r->agency->name ?? 'an agency'), $r->title.($r->urgent ? ' · urgent' : ''),
                $r->created_at, $r->created_at->copy()->addDays($r->status === 'paid' ? 5 : ($r->urgent ? 1 : 2)), '/admin/website-requests',
                $r->status === 'paid' ? 'Paid: start the work on Website requests and mark it done when it’s live.' : 'Send a price on Website requests. Work starts when they pay.',
                array_values(array_filter([['label' => 'Asked for', 'value' => $r->title], $r->page ? ['label' => 'Page', 'value' => $r->page] : null, $r->details ? ['label' => 'Details', 'value' => mb_strimwidth($r->details, 0, 300, '…')] : null])), $r->agency_id))->all());
    }

    /** @return list<array<string, mixed>> */
    private function apps(): array
    {
        $out = [];
        foreach (DeveloperApp::query()->where('review_status', 'pending')->oldest('id')->limit(self::LIMIT)->get() as $a) {
            $out[] = $this->item('app-'.$a->id, 'apps', 'app', 'App to review: '.$a->name, 'Asks for contact or buyer details', $a->updated_at, $a->updated_at?->copy()->addDays(3), '/admin/developers',
                'Check what the app does and why it needs the details it asks for, then approve or decline on Apps and developers.', []);
        }
        foreach (MarketingTemplate::query()->where('owner', 'designer')->where('status', 'in_review')->oldest('id')->limit(self::LIMIT)->get() as $t) {
            $at = $t->getAttribute('submitted_at');
            $since = $at instanceof CarbonInterface ? Carbon::instance($at) : $t->created_at;
            $out[] = $this->item('template-'.$t->id, 'apps', 'template', 'Template to review: '.$t->name, 'From a designer', $since, $since?->copy()->addDays(3), '/admin/templates',
                'Preview it on Design and templates, then publish it to the library or send it back with a note.', []);
        }

        return $out;
    }

    /**
     * @param  list<array{label: string, value: string}>  $facts
     * @param  array{label: string, url: string}|null  $action
     * @return array<string, mixed>
     */
    private function item(string $key, string $group, string $kind, string $title, string $detail, ?CarbonInterface $since, ?CarbonInterface $due, string $href, string $todo, array $facts, ?int $agencyId = null, ?array $action = null): array
    {
        return [
            'key' => $key, 'group' => $group, 'kind' => $kind, 'title' => $title, 'detail' => $detail,
            'since' => $since?->toIso8601String(), 'due' => $due?->toIso8601String(), 'state' => $this->state($due),
            'href' => $href, 'todo' => $todo, 'facts' => $facts, 'agency_id' => $agencyId, 'action' => $action, 'assignee' => null,
        ];
    }

    private function state(?CarbonInterface $due): string
    {
        if ($due === null) {
            return 'later';
        }
        $now = now('Australia/Sydney');
        $due = Carbon::instance($due)->setTimezone('Australia/Sydney');

        return match (true) {
            $due->lt($now) => 'overdue',
            $due->isSameDay($now) => 'today',
            $due->lt($now->copy()->addDays(3)) => 'soon',
            default => 'later',
        };
    }
}
