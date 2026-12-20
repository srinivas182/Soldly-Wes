<?php

namespace App\Domain\Marketplace;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Demo\Demo;
use App\Domain\Esign\Envelopes;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\SellerLeads;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\AgencyMarketplace;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\FullServiceMove;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Notifications\HelpTaskNotice;
use App\Domain\Pdf\TextReport;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Vault\Vault;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "Change to full service" (Sprint 10.5, decision 10): a private seller moves their listing to one
 * of the shortlisted agencies (or the one helping them). The agency names its commission, the
 * seller signs, and the listing moves with its documents, inspections, offers and buyers. The
 * agency pays SoldSolo a referral share of its commission, shown to the seller up front; a seller
 * who moves within 30 days of paying gets the unused part of their package back.
 */
class FullServiceMoves
{
    private const MOVABLE = [ListingStatus::Draft, ListingStatus::PendingApproval, ListingStatus::Active, ListingStatus::UnderOffer];

    /** Tables whose rows follow the listing to the agency. */
    private const FOLLOW = ['conversations', 'enquiries', 'offers', 'documents', 'envelopes', 'compliance_items', 'disclosure_links', 'sales', 'buyer_verifications'];

    public function __construct(
        private readonly MarketplaceRanking $ranking,
        private readonly MarketplaceDirectory $directory,
        private readonly HelpBookings $bookings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Agencies the seller can move to: the one helping them, then the top of the shortlist.
     *
     * @return list<array<string, mixed>>
     */
    public function options(Listing $listing): array
    {
        $ids = HelpTask::query()->where('listing_id', $listing->id)->whereNotNull('agency_id')->whereNotIn('status', ['cancelled', 'unmatched'])->latest('id')->pluck('agency_id')->unique()->values()->all();
        $suburb = $listing->suburb_id !== null ? Suburb::query()->find($listing->suburb_id) : null;
        if ($suburb !== null) {
            foreach (array_slice($this->ranking->rank($suburb, 'negotiate', false), 0, (int) config('marketplace.shortlist', 3)) as $row) {
                $ids[] = $row['marketplace']->agency_id;
            }
        }
        // Demo site: a tester's listing can be in a suburb with no map coordinates, which no radius
        // reaches; offer the demo agencies anyway so "Give it to an agent" can be tested (QA round 4, X-05).
        if ($ids === [] && Demo::enabled()) {
            foreach ($this->directory->eligibleAnywhere('negotiate')->take((int) config('marketplace.shortlist', 3)) as $marketplace) {
                $ids[] = $marketplace->agency_id;
            }
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $terms = AgencyMarketplace::query()->whereIn('agency_id', $ids)->where('active', true)->pluck('full_service_terms', 'agency_id');

        return array_values(array_filter(array_map(function (int $id) use ($terms): ?array {
            $agency = Agency::query()->find($id);
            if ($agency === null || ! $terms->has($id)) {
                return null;
            }

            return [...$this->directory->card($agency), 'full_service' => $terms[$id]];
        }, $ids)));
    }

    /**
     * What the seller would get back if they moved today (the unused part of the package, within 30 days).
     *
     * @return array{order: Order|null, cents: int, until: Carbon|null}
     */
    public function refundFor(Listing $listing): array
    {
        $order = Order::query()->where('listing_id', $listing->id)->where('kind', OrderKind::SellerPackage)->whereIn('status', [OrderStatus::Paid, OrderStatus::PartlyRefunded])
            ->latest('id')->with('items')->first();
        $paidAt = $listing->package_paid_at ?? $order?->paid_at;
        $days = (int) config('marketplace.refund_unused_days', 30);
        if ($order === null || $paidAt === null || $paidAt->isBefore(now()->subDays($days))) {
            return ['order' => null, 'cents' => 0, 'until' => null];
        }
        // Add-ons already bought (photos, signboard) are not refunded; the package is, for the days not used.
        $package = (int) $order->items->where('is_addon', false)->sum('total_cents');
        $used = min($days, (int) $paidAt->diffInDays(now()));
        $cents = min($order->refundableCents(), (int) round($package * ($days - $used) / $days));

        return ['order' => $order, 'cents' => $cents, 'until' => $paidAt->copy()->addDays($days)];
    }

    public function request(User $seller, Listing $listing, Agency $agency, ?string $note): FullServiceMove
    {
        if ($listing->seller_id !== $seller->id || $listing->agency_id !== null || ! in_array($listing->status, self::MOVABLE, true)) {
            throw ValidationException::withMessages(['agency_id' => 'This listing can\'t move to an agency.']);
        }
        if (! collect($this->options($listing))->contains('id', $agency->id)) {
            throw ValidationException::withMessages(['agency_id' => 'Choose one of the agencies shown.']);
        }
        if (FullServiceMove::query()->where('listing_id', $listing->id)->whereIn('status', FullServiceMove::OPEN)->exists()) {
            throw ValidationException::withMessages(['agency_id' => 'You have already asked an agency. Cancel that request first.']);
        }
        $move = FullServiceMove::query()->create([
            'listing_id' => $listing->id, 'seller_id' => $seller->id, 'agency_id' => $agency->id, 'status' => 'requested', 'seller_note' => $note,
            'referral_bps' => (int) config('marketplace.referral_bps', 2000),
            'help_task_id' => HelpTask::query()->where('listing_id', $listing->id)->where('agency_id', $agency->id)->latest('id')->value('id'),
        ]);
        $this->audit->log('full_service.requested', $listing, [], ['agency' => $agency->id], $seller);
        // The request is a seller lead for the agency, routed to an agent (Sprint 11.1).
        app(SellerLeads::class)->fullService($move);
        Notification::send($this->bookings->agencyPeople($agency->id), new HelpTaskNotice(null, 'A private seller wants full service', [
            "{$seller->name} would like your agency to sell {$listing->displayAddress()}.",
            $note !== null && trim($note) !== '' ? "Their note: {$note}" : '',
            'Name your commission and marketing costs. The seller signs, then the listing, its documents, inspections, offers and buyers move to you.',
        ], url('/agency/help/full-service/'.$move->id), 'Reply'));

        return $move;
    }

    public function accept(FullServiceMove $move, User $by, float $commissionPercent, int $marketingCents, ?string $note, ?int $agentUserId): void
    {
        if ($move->status !== 'requested') {
            throw ValidationException::withMessages(['commission_percent' => 'This request is no longer open.']);
        }
        $move->forceFill(['commission_percent' => number_format($commissionPercent, 2, '.', ''), 'marketing_cents' => $marketingCents, 'agency_note' => $note,
            'agent_user_id' => $agentUserId ?? $by->id, 'accepted_at' => now()])->save();
        $listing = $move->listing;
        $pdf = $this->agreement($move);
        $version = app(Vault::class)->store($listing, $pdf, 'full-service-'.$move->id.'.pdf', 'other', null, null, ['role' => 'seller', 'title' => 'Change to full service: '.$move->agency->name]);
        $envelope = app(Envelopes::class)->send($listing, $version->document, 'full_service', [
            ['role' => 'seller', 'name' => $move->seller->name, 'email' => $move->seller->email, 'mobile' => (string) ($move->seller->phone ?? $this->sellerMobile($move))],
        ], false, null, platform: true);
        $move->forceFill(['status' => 'agreement_sent', 'envelope_id' => $envelope->id])->save();
        $this->contacted($move, $by);
        $this->audit->log('full_service.accepted', $listing, [], ['agency' => $move->agency_id, 'commission' => $commissionPercent], $by);
        $move->seller->notify(new HelpTaskNotice(null, "{$move->agency->name} can sell your home", [
            "Commission: {$move->commission_percent}% of the sale price. Marketing: ".AgencyService::money($marketingCents).'.',
            "{$move->agency->name} pays ".Brand::name()." {$move->referralPercent()}% of its commission as a referral fee. It doesn't change what you pay.",
            'Sign the short agreement to move your listing. The agency will also give you its state agency agreement to sign.',
        ], url('/get-help/full-service'), 'Review and sign'));
    }

    public function decline(FullServiceMove $move, User $by, string $reason): void
    {
        if (! in_array($move->status, FullServiceMove::OPEN, true)) {
            throw ValidationException::withMessages(['reason' => 'This request is no longer open.']);
        }
        $this->close($move, 'declined', $reason, $by);
        $this->contacted($move, $by);
        $move->seller->notify(new HelpTaskNotice(null, "{$move->agency->name} can't take your listing", ["They said: {$reason}", 'You can ask another agency from your Get Help page.'], url('/get-help/full-service')));
    }

    public function cancel(FullServiceMove $move, User $seller): void
    {
        if (! in_array($move->status, FullServiceMove::OPEN, true)) {
            throw ValidationException::withMessages(['move' => 'This request is no longer open.']);
        }
        $this->close($move, 'cancelled', 'The seller cancelled.', $seller);
    }

    private function close(FullServiceMove $move, string $status, string $reason, ?User $by): void
    {
        $move->forceFill(['status' => $status, 'decline_reason' => $reason])->save();
        if ($move->envelope_id !== null) {
            Envelope::query()->whereKey($move->envelope_id)->where('status', 'sent')->update(['status' => 'voided', 'voided_at' => now(), 'void_reason' => 'Full service request closed']);
        }
        $this->audit->log('full_service.'.$status, $move->listing, [], ['agency' => $move->agency_id, 'reason' => $reason], $by);
    }

    public function envelopeFinished(Envelope $envelope): void
    {
        $move = FullServiceMove::query()->where('envelope_id', $envelope->id)->where('status', 'agreement_sent')->first();
        if ($move === null) {
            return;
        }
        if ($envelope->status === 'completed') {
            $this->move($move);
        } elseif (in_array($envelope->status, ['declined', 'voided'], true)) {
            $this->close($move, 'cancelled', 'The agreement was not signed.', null);
        }
    }

    /** The listing and everything with it moves to the agency. */
    public function move(FullServiceMove $move): void
    {
        $listing = $move->listing;
        if ($listing->agency_id !== null) {
            return;
        }
        $refund = $this->refundFor($listing);
        DB::transaction(function () use ($move, $listing): void {
            foreach (self::FOLLOW as $table) {
                DB::table($table)->where('listing_id', $listing->id)->whereNull('agency_id')->update(['agency_id' => $move->agency_id]);
            }
            // Buyers who enquired, booked or offered continue with the agency.
            $contactIds = DB::table('offers')->where('listing_id', $listing->id)->pluck('contact_id')
                ->merge(DB::table('inspection_attendances')->where('listing_id', $listing->id)->pluck('contact_id'))
                ->merge(DB::table('conversations')->where('listing_id', $listing->id)->pluck('contact_id'))->filter()->unique();
            DB::table('contacts')->whereIn('id', $contactIds)->whereNull('agency_id')->update(['agency_id' => $move->agency_id]);
            $listing->forceFill(['agency_id' => $move->agency_id, 'seller_id' => null, 'lead_agent_id' => $move->agent_user_id])->save();
            // Jobs not yet taken are withdrawn; booked jobs carry on.
            HelpTask::query()->where('listing_id', $listing->id)->whereIn('status', ['requested', 'offered'])->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => 'seller', 'cancel_reason' => 'Moved to full service']);
            $move->forceFill(['status' => 'moved', 'moved_at' => now()])->save();
        });
        if ($refund['order'] instanceof Order && $refund['cents'] > 0) {
            try {
                app(Payments::class)->refund($refund['order'], $refund['cents'], 'Moved to full service: unused package', null);
                $move->forceFill(['order_id' => $refund['order']->id, 'refund_cents' => $refund['cents']])->save();
            } catch (Throwable $e) {
                report($e);
            }
        }
        $this->audit->log('full_service.moved', $listing, ['agency_id' => null, 'seller_id' => $move->seller_id], ['agency_id' => $move->agency_id, 'refund' => $move->refund_cents]);
        $move->seller->notify(new HelpTaskNotice(null, "Your listing is now with {$move->agency->name}", [
            "{$move->agency->name} now looks after {$listing->displayAddress()}: its documents, inspections, offers and buyers have moved with it.",
            $move->refund_cents > 0 ? 'We\'ve refunded '.AgencyService::money($move->refund_cents).' for the unused part of your package.' : '',
            'Your agent will be in touch about the next steps.',
        ], url('/get-help/full-service')));
        Notification::send($this->bookings->agencyPeople($move->agency_id), new HelpTaskNotice(null, "Signed: {$listing->displayAddress()} is now yours", [
            'The seller signed. The listing, documents, inspections, offers and buyers are in your account.',
        ], url('/agency/help/full-service/'.$move->id), 'See it'));
    }

    /** When a moved listing sells, the referral share of the agency's commission falls due. */
    public function sold(Listing $listing): void
    {
        $move = FullServiceMove::query()->where('listing_id', $listing->id)->where('status', 'moved')->first();
        if ($move === null || $move->referral_due_cents !== null || $listing->sold_price === null) {
            return;
        }
        $commission = (int) round($listing->sold_price * 100 * (float) $move->commission_percent / 100);
        $move->forceFill(['sold_price' => $listing->sold_price, 'referral_due_cents' => (int) round($commission * $move->referral_bps / 10000)])->save();
        $this->audit->log('full_service.referral_due', $listing, [], ['due_cents' => $move->referral_due_cents]);
    }

    public function agreement(FullServiceMove $move): string
    {
        $listing = $move->listing;
        $agency = $move->agency;
        $refund = $this->refundFor($listing);

        return (new TextReport('Change to full service'))
            ->title('Change to full service')
            ->line('An agreement through '.Brand::name().' to move your listing to a licensed agency. The agency will also give you the agency agreement the law in your state requires.')
            ->heading('Who')
            ->field('Seller', $move->seller->name)
            ->field('Agency', ($agency->legal_name ?? $agency->name).($agency->abn ? ' (ABN '.$agency->abn.')' : ''))
            ->field('Agency licence', trim(($agency->licence_state ?? '').' '.($agency->licence_number ?? '')))
            ->field('Your agent', $move->agent->name ?? 'A licensed agent of the agency')
            ->heading('The property')
            ->field('Address', $listing->displayAddress())
            ->heading('What you pay the agency')
            ->field('Commission', $move->commission_percent.'% of the sale price (including GST), paid only if it sells')
            ->field('Marketing', AgencyService::money((int) $move->marketing_cents))
            ->line($move->agency_note ?? '')
            ->heading(Brand::name().'\'s referral fee')
            ->line("{$agency->name} pays ".Brand::name()." {$move->referralPercent()}% of its commission when the property sells. It is not added to what you pay.")
            ->heading('What moves')
            ->line('Your listing, documents, inspection times and attendees, offers, and the buyers who contacted you move to the agency. The agency becomes responsible for the sale. You follow it through the agency from then on.')
            ->heading('Your package')
            ->line($refund['cents'] > 0
                ? 'You paid for your '.Brand::name().' package less than '.(int) config('marketplace.refund_unused_days', 30).' days ago, so we refund the unused part: '.AgencyService::money($refund['cents']).' if you move today. Add-ons already provided are not refunded.'
                : 'Your '.Brand::name().' package is not refunded (it was paid more than '.(int) config('marketplace.refund_unused_days', 30).' days ago, or was free).')
            ->output();
    }

    private function contacted(FullServiceMove $move, ?User $by): void
    {
        $deal = PipelineDeal::query()->where('full_service_move_id', $move->id)->first();
        if ($deal !== null) {
            app(SellerLeads::class)->contacted($deal, $by);
        }
    }

    private function sellerMobile(FullServiceMove $move): string
    {
        return (string) HelpTask::query()->where('seller_id', $move->seller_id)->whereNotNull('seller_mobile')->latest('id')->value('seller_mobile');
    }
}
