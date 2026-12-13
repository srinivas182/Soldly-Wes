<?php

namespace App\Domain\Proposals;

use App\Domain\Agency\Models\Agency;
use App\Domain\Buyer\Matching\DemandCounter;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\AgencyReview;
use App\Domain\Pdf\TextReport;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Models\ProposalTemplate;
use App\Domain\Proposals\Notifications\ProposalForOwner;
use App\Domain\Proposals\Notifications\ProposalNews;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Valuation\PropertyType;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Digital proposals (Sprint 11.3): built from the agency's template and the prospect, with
 * comparable sales, SoldSolo buyer demand, the marketing plan and the commission; sent by a private
 * link; tracked by section; accepted online.
 */
class Proposals
{
    public function __construct(private readonly AuditLogger $audit, private readonly Outbox $outbox, private readonly Pipeline $pipeline) {}

    public function template(Agency $agency): ProposalTemplate
    {
        return ProposalTemplate::query()->firstOrCreate(['agency_id' => $agency->id], [
            'intro' => 'Thank you for inviting us to appraise your home. Here is how we would sell it, what we think it is worth, and what it costs.',
            'about' => "{$agency->name} is a licensed local agency.",
            'method_of_sale' => 'private_treaty',
            'marketing' => [['item' => 'Professional photography', 'cost_cents' => 45000], ['item' => 'realestate.com.au listing', 'cost_cents' => 150000], ['item' => 'Domain listing', 'cost_cents' => 80000], ['item' => 'Signboard', 'cost_cents' => 35000]],
            'fees_note' => 'Commission is payable only if the property sells. Marketing costs are payable whether or not it sells.',
        ]);
    }

    public function create(PipelineDeal $deal, User $agent): Proposal
    {
        $agency = Agency::query()->findOrFail($deal->agency_id);
        $template = $this->template($agency);
        $price = $deal->expected_price;
        $token = Str::random(40);
        $proposal = Proposal::query()->create([
            'agency_id' => $agency->id, 'pipeline_deal_id' => $deal->id, 'agent_id' => $agent->id, 'token_hash' => hash('sha256', $token),
            'token_encrypted' => Crypt::encryptString($token), 'status' => 'draft', 'intro' => $template->intro, 'about' => $template->about,
            'method_of_sale' => $template->method_of_sale, 'price_low' => $price !== null ? (int) (round($price * 0.95 / 10000) * 10000) : null,
            'price_high' => $price !== null ? (int) (round($price * 1.04 / 10000) * 10000) : null, 'comparables' => [], 'marketing' => $template->marketing ?? [],
            'commission_percent' => $deal->commission_percent ?? $template->commission_percent, 'fees_note' => $template->fees_note,
            'demand' => $this->demand($deal, $price), 'reviews' => $this->reviews($agency),
        ]);
        $this->audit->log('proposal.created', $proposal, [], ['deal' => $deal->id], $agent);

        return $proposal;
    }

    /**
     * Recent sales on SoldSolo near the property, with their price disclosed: the agent picks from these.
     *
     * @return list<array{address: string, price: int, sold: string, source: string}>
     */
    public function suggestions(PipelineDeal $deal): array
    {
        if ($deal->suburb_id === null) {
            return [];
        }

        return array_values(Listing::acrossAgencies()->where('is_sandbox', false)->where('suburb_id', $deal->suburb_id)->where('status', ListingStatus::Sold->value)->where('sold_price_disclosed', true)
            ->whereNotNull('sold_price')->where('sold_at', '>=', now()->subMonths(12))
            ->when($deal->property_type !== null, fn ($q) => $q->where('property_type', $deal->property_type))
            ->latest('sold_at')->limit(8)->get()
            ->map(fn (Listing $l) => ['address' => $l->displayAddress(), 'price' => (int) $l->sold_price, 'sold' => (string) $l->sold_at?->toDateString(), 'source' => Brand::name()])->all());
    }

    /**
     * What must be fixed before the proposal can go (state rules on price advice, and a recipient).
     *
     * @return list<string>
     */
    public function problems(Proposal $proposal): array
    {
        $deal = $proposal->deal;
        $state = strtoupper((string) ($deal->suburb->state ?? ''));
        $problems = [];
        if ($deal->email === null) {
            $problems[] = 'Add the owner\'s email address on the prospect, so the proposal can be sent.';
        }
        if ($proposal->price_low !== null || $proposal->price_high !== null) {
            if (in_array($state, ['VIC', 'QLD'], true) && count($proposal->comparables ?? []) < 3) {
                $problems[] = $state === 'VIC' ? 'In Victoria a price estimate must take into account the three most comparable sales. Add at least three.' : 'In Queensland a suggested price needs a comparative market analysis of at least three comparable properties. Add at least three.';
            }
            if ($state === 'VIC' && $proposal->price_low !== null && $proposal->price_high !== null && $proposal->price_high > $proposal->price_low * 1.1) {
                $problems[] = 'In Victoria the price range can be at most 10% (for example $500,000 to $550,000).';
            }
        }
        if ($proposal->commission_percent === null) {
            $problems[] = 'Add the commission.';
        }

        return $problems;
    }

    public function send(Proposal $proposal, User $by): void
    {
        $problems = $this->problems($proposal);
        if ($problems !== []) {
            throw ValidationException::withMessages(['proposal' => $problems]);
        }
        $first = $proposal->sent_at === null;
        $proposal->forceFill(['status' => 'sent', 'sent_at' => $proposal->sent_at ?? now()])->save();
        $deal = $proposal->deal;
        Notification::route('mail', (string) $deal->email)->notify(new ProposalForOwner($proposal));
        if (in_array($deal->stage, ['new', 'appraisal_booked', 'appraised'], true)) {
            $this->pipeline->move($deal, 'proposal_sent', $by);
        }
        $this->pipeline->activity($deal, $by, 'email', $first ? 'Proposal sent' : 'Proposal sent again');
        $this->audit->log('proposal.sent', $proposal, [], [], $by);
        $this->outbox->record('proposal', $proposal->id, 'proposal.sent', ['deal' => $deal->id], $proposal->agency_id);
    }

    public function viewed(Proposal $proposal, string $section, int $seconds, string $device): void
    {
        if (! array_key_exists($section, Proposal::SECTIONS + ['open' => 'Opened'])) {
            return;
        }
        $proposal->views()->create(['section' => $section, 'seconds' => max(0, min($seconds, 3600)), 'device' => $device]);
        if ($section !== 'open') {
            return;
        }
        $first = $proposal->first_viewed_at === null;
        $proposal->forceFill(['first_viewed_at' => $proposal->first_viewed_at ?? now(), 'last_viewed_at' => now(), 'view_count' => $proposal->view_count + 1])->save();
        if ($first) {
            $proposal->agent->notify(new ProposalNews($proposal, 'opened'));
            $this->outbox->record('proposal', $proposal->id, 'proposal.viewed', [], $proposal->agency_id);
        }
    }

    public function accept(Proposal $proposal, string $name): void
    {
        if ($proposal->status !== 'sent') {
            throw ValidationException::withMessages(['name' => 'This proposal can no longer be accepted. Contact your agent.']);
        }
        $proposal->forceFill(['status' => 'accepted', 'accepted_at' => now(), 'accepted_name' => trim($name)])->save();
        $this->pipeline->activity($proposal->deal, null, 'note', trim($name).' accepted the proposal online');
        $proposal->agent->notify(new ProposalNews($proposal, 'accepted'));
        $this->audit->log('proposal.accepted', $proposal, [], ['name' => trim($name)]);
        $this->outbox->record('proposal', $proposal->id, 'proposal.accepted', ['deal' => $proposal->pipeline_deal_id], $proposal->agency_id);
    }

    public function question(Proposal $proposal, string $text): void
    {
        $this->pipeline->activity($proposal->deal, null, 'note', 'Question from the owner: '.trim($text));
        $proposal->agent->notify(new ProposalNews($proposal, 'question', trim($text)));
    }

    public function pdf(Proposal $proposal): string
    {
        $proposal->loadMissing(['agency', 'agent', 'deal']);
        $money = fn (int $dollars) => '$'.number_format($dollars);
        $r = (new TextReport('Proposal: '.$proposal->deal->address))->title('Proposal for '.$proposal->deal->address)
            ->line('Prepared for '.$proposal->deal->name.' by '.$proposal->agent->name.', '.$proposal->agency->name.', on '.($proposal->sent_at ?? $proposal->created_at)->format('j F Y').'.');
        if ($proposal->intro !== null) {
            $r->line($proposal->intro);
        }
        $r->heading('Price');
        $r->line($proposal->price_low !== null ? 'We estimate '.$money($proposal->price_low).($proposal->price_high !== null && $proposal->price_high !== $proposal->price_low ? ' to '.$money($proposal->price_high) : '').'.' : 'We will advise on price after the appraisal.');
        foreach ($proposal->comparables ?? [] as $c) {
            $r->line('• '.$c['address'].': '.$money((int) $c['price']).', sold '.$c['sold'].(isset($c['notes']) && $c['notes'] ? ' ('.$c['notes'].')' : ''));
        }
        if (($proposal->demand['count'] ?? null) !== null) {
            $r->heading('Buyers looking now')->line(($proposal->demand['count']).' buyers on '.Brand::name().' are looking for a home like this.');
        }
        $r->heading('Method of sale')->line(Proposal::METHODS[$proposal->method_of_sale] ?? $proposal->method_of_sale);
        $r->heading('Marketing');
        foreach ($proposal->marketing ?? [] as $m) {
            $r->field($m['item'], '$'.number_format($m['cost_cents'] / 100, 2));
        }
        $r->field('Total marketing', '$'.number_format($proposal->marketingTotal() / 100, 2));
        $r->heading('Commission and fees')->field('Commission', ($proposal->commission_percent ?? '—').'% of the sale price, including GST');
        if ($proposal->fees_note !== null) {
            $r->line($proposal->fees_note);
        }
        if ($proposal->about !== null) {
            $r->heading('About '.$proposal->agency->name)->line($proposal->about);
        }

        return $r->output();
    }

    /**
     * @return array{count: int|null, strong: int|null}|null
     */
    private function demand(PipelineDeal $deal, ?int $price): ?array
    {
        $suburb = $deal->suburb;
        if ($suburb === null) {
            return null;
        }
        $counter = app(DemandCounter::class);
        $shown = $counter->display($counter->forProperty($suburb, PropertyType::tryFrom((string) $deal->property_type) ?? PropertyType::House, null, $price));

        return ['count' => $shown['count'], 'strong' => $shown['strong']];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reviews(Agency $agency): array
    {
        return array_values(AgencyReview::query()->with('seller')->where('agency_id', $agency->id)->where('status', 'live')->where('stars', '>=', 4)->latest('id')->limit(3)->get()
            ->map(fn (AgencyReview $r) => $r->toPublicArray())->all());
    }
}
