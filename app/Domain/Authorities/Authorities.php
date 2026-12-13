<?php

namespace App\Domain\Authorities;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Authorities\Models\ListingAuthority;
use App\Domain\Authorities\Notifications\AuthorityNotice;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Phone;
use App\Domain\Esign\Envelopes;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Pdf\TextReport;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\BusinessHours;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Vault\Vault;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Online listing authorities (Sprint 11.4): filled in from the proposal, checked against the
 * state's rules (NSW guide and cooling-off, QLD 90-day cap and comparables, VIC estimated selling
 * price), e-signed by every owner and the agent, and turned into a draft listing with its vendors.
 */
class Authorities
{
    /** Longest sole or exclusive appointment for residential sales in Queensland. */
    private const QLD_MAX_DAYS = 90;

    public function __construct(private readonly AuditLogger $audit, private readonly Outbox $outbox, private readonly Pipeline $pipeline) {}

    /** The proposal to start from: the accepted or sent one, otherwise the latest draft (Sprint 24.2). */
    public function proposalFor(PipelineDeal $deal): ?Proposal
    {
        return Proposal::query()->where('pipeline_deal_id', $deal->id)->whereIn('status', ['accepted', 'sent'])->latest('accepted_at')->latest('id')->first()
            ?? Proposal::query()->where('pipeline_deal_id', $deal->id)->latest('id')->first();
    }

    /** While it is being prepared, the authority picks up the proposal's price, sales, commission and marketing. */
    public function copyFromProposal(ListingAuthority $authority, User $by): bool
    {
        $deal = $authority->deal;
        $proposal = $authority->status === 'draft' ? $this->proposalFor($deal) : null;
        if ($proposal === null) {
            return false;
        }
        $authority->forceFill([
            'proposal_id' => $proposal->id, 'authority_type' => $proposal->method_of_sale === 'auction' ? 'auction' : $authority->authority_type,
            'price_low' => $proposal->price_low ?? $authority->price_low, 'price_high' => $proposal->price_high ?? $authority->price_high,
            'comparables' => $proposal->comparables ?? [], 'commission_percent' => $proposal->commission_percent ?? $authority->commission_percent,
            'marketing' => $proposal->marketing ?? [],
        ])->save();
        $this->audit->log('authority.copied_from_proposal', $authority, [], ['proposal' => $proposal->id], $by);

        return true;
    }

    public function prepare(PipelineDeal $deal, User $agent): ListingAuthority
    {
        $proposal = $this->proposalFor($deal);
        $state = strtoupper((string) ($deal->suburb->state ?? Agency::query()->whereKey($deal->agency_id)->value('licence_state') ?? 'NSW'));
        $authority = ListingAuthority::query()->create([
            'agency_id' => $deal->agency_id, 'pipeline_deal_id' => $deal->id, 'proposal_id' => $proposal?->id, 'agent_id' => $agent->id, 'state' => $state, 'form' => 'soldly',
            'authority_type' => $proposal?->method_of_sale === 'auction' ? 'auction' : 'exclusive', 'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays($state === 'QLD' ? self::QLD_MAX_DAYS : 90)->toDateString(),
            'price_low' => $proposal->price_low ?? $deal->expected_price, 'price_high' => $proposal->price_high ?? null, 'comparables' => $proposal->comparables ?? [],
            'commission_percent' => $proposal->commission_percent ?? $deal->commission_percent ?? '0.00', 'marketing' => $proposal->marketing ?? [],
            'owners' => [['name' => $deal->name, 'email' => (string) $deal->email, 'mobile' => (string) $deal->phone]],
        ]);
        $this->audit->log('authority.prepared', $authority, [], ['deal' => $deal->id], $agent);

        return $authority;
    }

    /**
     * What stops the authority going out, by the state's rules.
     *
     * @return list<string>
     */
    public function problems(ListingAuthority $a): array
    {
        $p = [];
        if ($a->owners === []) {
            $p[] = 'Add every owner who signs.';
        }
        foreach ($a->owners as $i => $o) {
            if ($o['email'] === '' || ! Phone::isMobile(Phone::normalise($o['mobile']))) {
                $p[] = 'Owner '.($i + 1).' needs an email address and an Australian mobile (they confirm it with a code when signing).';
            }
        }
        if ($this->agentMobile($a) === null) {
            $p[] = 'Add your mobile to your agent profile: the agent signs too.';
        }
        if ($a->ends_on->lte($a->starts_on)) {
            $p[] = 'The end date must be after the start date.';
        }
        if ($a->state === 'QLD' && in_array($a->authority_type, ['sole', 'exclusive', 'auction'], true) && $a->starts_on->diffInDays($a->ends_on) > self::QLD_MAX_DAYS) {
            $p[] = 'In Queensland a sole or exclusive appointment can run for at most 90 days.';
        }
        if ($a->state === 'QLD' && $a->price_low !== null && count($a->comparables ?? []) < 3) {
            $p[] = 'In Queensland a suggested price needs a comparative market analysis of at least three comparable properties.';
        }
        if ($a->state === 'VIC') {
            if ($a->price_low === null) {
                $p[] = 'In Victoria the authority must state your estimated selling price.';
            } elseif ($a->price_high !== null && $a->price_high > $a->price_low * 1.1) {
                $p[] = 'In Victoria the estimated selling price can be a single price or a range of at most 10%.';
            }
            if (count($a->comparables ?? []) < 3) {
                $p[] = 'In Victoria the estimated selling price must take into account the three most comparable sales. Add three.';
            }
        }
        if ($a->form === 'upload' && $a->upload_path === null) {
            $p[] = 'Upload your signed-ready agency agreement as a PDF.';
        }
        if ($a->form === 'upload' && $a->state === 'NSW' && ! $a->guide_confirmed) {
            $p[] = 'Confirm the owners were given the NSW guide and the proposed agreement at least one business day ago.';
        }
        if ($a->cooling_off_waived && $a->state !== 'NSW') {
            $p[] = 'Only NSW agreements have a cooling-off period to waive.';
        }

        return $p;
    }

    /**
     * Sends it: in NSW (SoldSolo's form) the guide and the proposed agreement go first and signing
     * opens one business day later; everywhere else it goes for signing at once.
     */
    public function send(ListingAuthority $a, User $by): void
    {
        $problems = $this->problems($a);
        if ($problems !== []) {
            throw ValidationException::withMessages(['authority' => $problems]);
        }
        if ($a->status !== 'draft') {
            throw ValidationException::withMessages(['authority' => 'This authority has already gone out.']);
        }
        $this->ensureListing($a);
        if ($a->state === 'NSW' && $a->form === 'soldly') {
            $a->forceFill(['status' => 'guide_sent', 'guide_sent_at' => now(), 'signing_opens_at' => BusinessHours::addDays(now(), 1, 'NSW')])->save();
            $guide = (array) config('marketplace.agreements.NSW');
            foreach ($a->owners as $o) {
                Notification::route('mail', $o['email'])->notify(new AuthorityNotice($a, 'guide', [
                    "Before you sign the agency agreement for {$a->deal->address}, please read the NSW Fair Trading guide \"".($guide['guide'] ?? 'Agency agreements for the sale of residential property').'": '.($guide['guide_url'] ?? ''),
                    'The proposed agreement is attached. We\'ll send it for signing on '.$a->signing_opens_at?->copy()->setTimezone('Australia/Sydney')->format('l j F').'.',
                ], $this->pdf($a)));
            }
            $this->audit->log('authority.guide_sent', $a, [], [], $by);

            return;
        }
        $this->sendForSigning($a);
        $this->audit->log('authority.sent', $a, [], [], $by);
    }

    /** NSW authorities whose guide went out a business day ago go for signing. */
    public function tick(): int
    {
        $n = 0;
        ListingAuthority::query()->where('status', 'guide_sent')->where('signing_opens_at', '<=', now())->each(function (ListingAuthority $a) use (&$n): void {
            $this->sendForSigning($a);
            $n++;
        });
        // Authorities ending within 14 days remind the agent once.
        ListingAuthority::query()->where('status', 'signed')->whereNull('reminded_at')->whereDate('ends_on', '<=', now()->addDays(14)->toDateString())->with('agent')->each(function (ListingAuthority $a): void {
            $a->agent->notify(new AuthorityNotice($a, 'expiring', ['The authority for '.$a->deal->address.' ends on '.$a->ends_on->format('j F Y').'.', $a->state === 'QLD' ? 'In Queensland, reappoint using Part 10 of the Form 6 before it expires, or a new Form 6.' : 'Talk to the owners about extending it.']));
            $a->forceFill(['reminded_at' => now()])->save();
        });

        return $n;
    }

    private function sendForSigning(ListingAuthority $a): void
    {
        $listing = $this->ensureListing($a);
        $bytes = $a->form === 'upload' && $a->upload_path !== null ? (string) Storage::disk((string) config('compliance.vault.disk', 'local'))->get($a->upload_path) : $this->pdf($a);
        $version = app(Vault::class)->store($listing, $bytes, 'listing-authority-'.$a->id.'.pdf', 'other', null, null, ['role' => 'agent', 'title' => 'Listing authority']);
        $signers = array_map(fn (array $o) => ['role' => 'seller', 'name' => $o['name'], 'email' => $o['email'], 'mobile' => $o['mobile']], $a->owners);
        $signers[] = ['role' => 'agent', 'name' => $a->agent->name, 'email' => $a->agent->email, 'mobile' => (string) $this->agentMobile($a)];
        $envelope = app(Envelopes::class)->send($listing, $version->document, 'agency_agreement', $signers, false, $a->agent, platform: true);
        $a->forceFill(['status' => 'signing', 'envelope_id' => $envelope->id])->save();
        $this->pipeline->activity($a->deal, $a->agent, 'email', 'Listing authority sent for signing');
    }

    public function envelopeFinished(Envelope $envelope): void
    {
        $a = ListingAuthority::query()->where('envelope_id', $envelope->id)->where('status', 'signing')->first();
        if ($a === null) {
            return;
        }
        if ($envelope->status !== 'completed') {
            $this->cancel($a, null, 'The authority was not signed.');

            return;
        }
        DB::transaction(function () use ($a): void {
            $a->forceFill(['status' => 'signed', 'signed_at' => now(),
                'cooling_off_ends_at' => $a->state === 'NSW' && ! $a->cooling_off_waived ? BusinessHours::coolingOffEnd(now(), 'NSW') : null])->save();
            $listing = $this->ensureListing($a);
            // Just-sold marketing may show the address and disclosed price only if the vendor agreed (Sprint 12.5).
            $listing->forceFill(['just_sold_consent' => $a->just_sold_consent])->save();
            $this->vendors($a, $listing);
            $a->deal->forceFill(['listing_id' => $listing->id])->save();
        });
        $this->pipeline->move($a->deal, 'authority_signed', null);
        $this->audit->log('authority.signed', $a, [], ['cooling_off_ends_at' => $a->cooling_off_ends_at?->toIso8601String()]);
        $this->outbox->record('authority', $a->id, 'authority.signed', ['listing_id' => $a->listing_id], $a->agency_id);
        $a->agent->notify(new AuthorityNotice($a, 'signed', [
            'Every owner signed the listing authority for '.$a->deal->address.'. The draft listing is ready in the Listing Studio.',
            $a->cooling_off_ends_at !== null ? 'NSW cooling-off: the owners can cancel until '.$a->cooling_off_ends_at->copy()->setTimezone('Australia/Sydney')->format('g:ia l j F').'. Don\'t advertise until then; the listing can\'t go live before it ends.' : '',
        ]));
    }

    public function cancel(ListingAuthority $a, ?User $by, string $reason): void
    {
        if (in_array($a->status, ['signed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['authority' => 'This authority can no longer be cancelled here.']);
        }
        if ($a->envelope_id !== null) {
            Envelope::query()->whereKey($a->envelope_id)->where('status', 'sent')->update(['status' => 'voided', 'voided_at' => now(), 'void_reason' => $reason]);
        }
        $a->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
        if ($a->listing !== null && $a->listing->status === ListingStatus::Draft) {
            $a->listing->delete();
        }
        $this->audit->log('authority.cancelled', $a, [], ['reason' => $reason], $by);
    }

    /**
     * Victoria: when the estimated selling price stops being reasonable, the owners are told in
     * writing and the authority is updated.
     */
    public function changePrice(ListingAuthority $a, User $by, int $low, ?int $high): void
    {
        if ($a->status !== 'signed') {
            throw ValidationException::withMessages(['price_low' => 'Change the price on the authority before it is sent.']);
        }
        if ($a->state === 'VIC' && $high !== null && $high > $low * 1.1) {
            throw ValidationException::withMessages(['price_high' => 'In Victoria the range can be at most 10%.']);
        }
        $changes = $a->price_changes ?? [];
        $changes[] = ['low' => $low, 'high' => $high, 'at' => now()->toIso8601String(), 'by' => $by->name];
        $a->forceFill(['price_low' => $low, 'price_high' => $high, 'price_changes' => $changes])->save();
        $text = 'The estimated selling price for '.$a->deal->address.' is now $'.number_format($low).($high !== null && $high !== $low ? ' to $'.number_format($high) : '').'.';
        foreach ($a->owners as $o) {
            Notification::route('mail', $o['email'])->notify(new AuthorityNotice($a, 'price', [$text, 'Your listing authority has been updated with the new estimate. Contact '.$by->name.' with any questions.']));
        }
        if ($a->listing !== null) {
            app(Vault::class)->store($a->listing, (new TextReport('Estimated selling price update'))->title('Estimated selling price update')->line($text)->line('Updated by '.$by->name.' on '.now('Australia/Melbourne')->format('j F Y').'.')->output(),
                'esp-update-'.$a->id.'-'.count($changes).'.pdf', 'other', null, $by, ['role' => 'agent', 'title' => 'Estimated selling price update']);
        }
        $this->audit->log('authority.price_changed', $a, [], ['low' => $low, 'high' => $high], $by);
    }

    /** The draft agency listing the authority is for (made when it first goes out, so it can be signed against). */
    public function ensureListing(ListingAuthority $a): Listing
    {
        if ($a->listing !== null) {
            return $a->listing;
        }
        $deal = $a->deal;
        $suburb = $deal->suburb;
        $first = trim(explode(',', $deal->address)[0]);
        $number = null;
        $street = $first;
        if (preg_match('/^([\w\/-]*\d[\w\/-]*)\s+(.+)$/u', $first, $m) === 1) {
            [$number, $street] = [$m[1], $m[2]];
        }
        $listing = Listing::acrossAgencies()->create([
            'agency_id' => $a->agency_id, 'lead_agent_id' => $a->agent_id, 'listing_type' => ListingType::Sale, 'category' => PropertyCategory::Residential,
            'property_type' => $deal->property_type ?? 'house', 'sale_method' => $a->authority_type === 'auction' ? SaleMethod::Auction : SaleMethod::PrivateTreaty,
            'street_number' => $number, 'street_name' => $street, 'suburb_id' => $suburb?->id, 'suburb_name' => $suburb->name ?? '',
            'state' => $a->state, 'postcode' => $suburb->postcode ?? '', 'price_min' => $a->price_low, 'price_max' => $a->price_high ?? $a->price_low,
            'source' => 'authority',
        ]);
        $a->forceFill(['listing_id' => $listing->id])->save();
        $a->setRelation('listing', $listing);

        return $listing;
    }

    private function vendors(ListingAuthority $a, Listing $listing): void
    {
        $contacts = app(Contacts::class);
        $first = null;
        foreach ($a->owners as $o) {
            $c = $contacts->match(['agency_id' => $a->agency_id, 'owner_user_id' => null], $o['name'], $o['email'], $o['mobile'], 'listing_authority', 'vendor');
            $first ??= $c;
        }
        if ($first !== null) {
            $settings = ListingOfferSettings::query()->firstOrCreate(['listing_id' => $listing->id]);
            $settings->forceFill(['vendor_contact_id' => $settings->vendor_contact_id ?? $first->id, 'vendor_token' => $settings->vendor_token ?? Str::random(40)])->save();
        }
    }

    private function agentMobile(ListingAuthority $a): ?string
    {
        $profile = AgentProfile::acrossAgencies()->where('agency_id', $a->agency_id)->where('user_id', $a->agent_id)->first();
        $mobile = Phone::normalise($profile->phone ?? $a->agent->phone);

        return Phone::isMobile($mobile) ? $mobile : null;
    }

    public function pdf(ListingAuthority $a): string
    {
        $a->loadMissing(['agency', 'agent', 'deal']);
        $tz = (string) config('sale.timezones.'.$a->state, 'Australia/Sydney');
        $money = fn (?int $d) => $d === null ? '' : '$'.number_format($d);
        $title = match ($a->state) {
            'QLD' => 'Appointment of real estate agent (Property Occupations Form 6 particulars)',
            'VIC' => 'Exclusive sale authority',
            'NSW' => 'Exclusive agency agreement for the sale of residential property',
            default => 'Sale authority',
        };
        $r = (new TextReport($title))->title($title)
            ->line('Prepared through '.Brand::name().'. The wording for each state is confirmed by the agency\'s lawyer; it does not replace legal advice.')
            ->heading('Parties');
        foreach ($a->owners as $i => $o) {
            $r->field('Owner '.($i + 1), "{$o['name']} ({$o['email']}, {$o['mobile']})");
        }
        $r->field('Agency', ($a->agency->legal_name ?? $a->agency->name).($a->agency->abn ? ' (ABN '.$a->agency->abn.')' : ''))
            ->field('Licence', trim(($a->agency->licence_state ?? '').' '.($a->agency->licence_number ?? '')))
            ->field('Agent', $a->agent->name)
            ->heading('The property')
            ->field('Address', $a->deal->address);
        if ($a->title_reference !== null) {
            $r->field('Title reference', $a->title_reference);
        }
        $r->heading('The authority')
            ->field('Type', ListingAuthority::TYPES[$a->authority_type] ?? $a->authority_type)
            ->field('Starts', $a->starts_on->format('j F Y'))
            ->field('Ends', $a->ends_on->format('j F Y'));
        if ($a->price_low !== null) {
            $r->field($a->state === 'VIC' ? "Agent's estimated selling price" : 'Price guide', $money($a->price_low).($a->price_high !== null && $a->price_high !== $a->price_low ? ' to '.$money($a->price_high) : ''));
        }
        if (in_array($a->state, ['VIC', 'QLD'], true) && ($a->comparables ?? []) !== []) {
            $r->line($a->state === 'VIC' ? 'The three most comparable sales taken into account:' : 'Comparative market analysis:');
            foreach ($a->comparables ?? [] as $c) {
                $r->line('• '.$c['address'].': '.$money((int) $c['price']).', sold '.$c['sold']);
            }
        }
        $r->heading('Commission and costs')
            ->field('Commission', $a->commission_percent.'% of the sale price, including GST, payable on settlement'.($a->commission_note ? ' ('.$a->commission_note.')' : ''));
        $total = 0;
        foreach ($a->marketing ?? [] as $m) {
            $r->field($m['item'], '$'.number_format($m['cost_cents'] / 100, 2));
            $total += (int) $m['cost_cents'];
        }
        $r->field('Total marketing (payable whether or not the property sells)', '$'.number_format($total / 100, 2));
        $r->heading('Rebates, referral fees and other disclosures')->line($a->disclosures !== null && trim($a->disclosures) !== '' ? $a->disclosures : 'None.');
        if ($a->state === 'NSW') {
            $r->heading('Cooling-off')->line($a->cooling_off_waived
                ? 'The owners received this agreement and the approved guide at least one business day before signing and waive the cooling-off period by signing below.'
                : 'You may cancel this agreement by written notice to the agent before 5pm on the next business day or Saturday after you sign it.');
        }
        if ($a->state === 'VIC') {
            $r->heading('Cooling-off')->line('There is no cooling-off period after signing a sales authority in Victoria.');
        }
        $r->heading('Signing')->line('Signed electronically by every owner and the agent through '.Brand::name().' e-signing. Prepared on '.now($tz)->format('j F Y').'.');

        return $r->output();
    }
}
