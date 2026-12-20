<?php

namespace App\Domain\Leads;

use App\Domain\Agency\Models\Agency;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\AppraisalQr\AppraisalQrCode;
use App\Domain\Leads\Models\LeadContext;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Marketplace\Models\FullServiceMove;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Models\User;

/**
 * Seller prospects entering an agency's pipeline (Sprint 11.1): appraisal requests from its own
 * storefront and private sellers asking it for full service. Each is routed to an agent at once.
 */
class SellerLeads
{
    public function __construct(private readonly LeadRouter $router, private readonly AuditLogger $audit, private readonly AgencyAppraisals $sharing) {}

    /**
     * @param  array{name: string, email: string, phone?: string|null, message?: string|null}  $data
     */
    public function appraisalRequest(Agency $agency, PriceEstimate $estimate, array $data, ?User $user, ?AppraisalQrCode $qr = null): PipelineDeal
    {
        $deal = PipelineDeal::query()->create([
            'agency_id' => $agency->id, 'name' => trim($data['name']), 'email' => mb_strtolower(trim($data['email'])), 'phone' => $data['phone'] ?? null,
            'address' => $estimate->address_label, 'suburb_id' => $estimate->suburb_id, 'property_type' => $estimate->property_type->value,
            'source' => 'appraisal_request', 'stage' => 'new', 'expected_price' => $estimate->mid, 'price_estimate_id' => $estimate->id,
            'message' => $data['message'] ?? null,
        ]);
        $deal->forceFill(['stage_changed_at' => now()])->save();
        $this->audit->log('deal.created', $deal, [], ['source' => 'appraisal_request', 'qr' => $qr?->id], $user);
        if ($qr !== null) { // from an Appraisal QR (Sprint 45.1): counted against it, and an agent's QR goes to that agent
            $deal->forceFill(['appraisal_qr_id' => $qr->id])->save();
        }
        if ($qr?->user_id !== null) {
            $suburb = $deal->suburb_id !== null ? Suburb::query()->find($deal->suburb_id) : null;
            $this->router->assign($agency, 'deal', $deal->id, new LeadContext('appraisal_request', $deal->suburb_id, $deal->property_type, null, null, null, strtoupper((string) ($suburb->state ?? 'NSW')), $qr->user_id));
        } else {
            $this->router->deal($deal);
        }

        return $deal->refresh();
    }

    /**
     * An appraisal request from the main site's Find an agent (Sprint 29.3): to a named agent, or to
     * the agency to share out by its own rules.
     *
     * @param  array{name: string, email: string, phone?: string|null, address: string, suburb_id?: int|null, property_type?: string|null, timing?: string|null, message?: string|null}  $data
     */
    public function directAppraisal(Agency $agency, ?int $agentUserId, array $data, ?User $user, string $from = 'main_site', ?int $contactId = null): PipelineDeal
    {
        $message = trim(implode("\n", array_filter([
            isset($data['timing']) && $data['timing'] !== '' ? 'Thinking of selling: '.$data['timing'] : null,
            $data['message'] ?? null,
        ])));
        $deal = PipelineDeal::query()->create([
            'agency_id' => $agency->id, 'name' => trim($data['name']), 'email' => mb_strtolower(trim($data['email'])), 'phone' => $data['phone'] ?? null,
            'address' => trim($data['address']), 'suburb_id' => $data['suburb_id'] ?? null, 'property_type' => $data['property_type'] ?? null,
            'source' => 'appraisal_request', 'stage' => 'new', 'message' => $message !== '' ? $message : null,
        ]);
        $deal->forceFill(['stage_changed_at' => now(), 'contact_id' => $contactId])->save();
        $this->audit->log('deal.created', $deal, [], ['source' => 'appraisal_request', 'from' => $from], $user);
        $suburb = $deal->suburb_id !== null ? Suburb::query()->find($deal->suburb_id) : null;
        $state = strtoupper((string) ($suburb->state ?? 'NSW'));
        // Sent to the agency, not a named agent: the agency's own choice (Sprint 29.6).
        if ($agentUserId === null) {
            $agentUserId = $this->sharing->namedAgent($agency);
            if ($agentUserId === null && $this->sharing->offerToClaim($agency, $deal, $state)) {
                return $deal->refresh();
            }
        }
        $context = new LeadContext('appraisal_request', $deal->suburb_id, $deal->property_type, null, null, null, $state, $agentUserId);
        $this->router->assign($agency, 'deal', $deal->id, $context);

        return $deal->refresh();
    }

    /**
     * A seller confirmed their mobile to see an agent's services and fees (Sprint 35.6): a verified
     * seller lead for that agent. A repeat from the same mobile within 30 days updates the same lead.
     *
     * @param  array{name: string, email: string, phone: string, place: string, suburb_id?: int|null}  $data
     */
    public function servicesView(Agency $agency, int $agentUserId, array $data): PipelineDeal
    {
        $existing = PipelineDeal::query()->where('agency_id', $agency->id)->where('source', 'services_view')->where('phone', $data['phone'])
            ->where('created_at', '>=', now()->subDays(30))->first();
        if ($existing !== null) {
            $existing->forceFill(['phone_verified_at' => now()])->save();

            return $existing;
        }
        $deal = PipelineDeal::query()->create([
            'agency_id' => $agency->id, 'name' => trim($data['name']), 'email' => mb_strtolower(trim($data['email'])), 'phone' => $data['phone'],
            'address' => trim($data['place']), 'suburb_id' => $data['suburb_id'] ?? null, 'source' => 'services_view', 'stage' => 'new',
            'message' => 'Confirmed their mobile and looked at your services and fees.',
        ]);
        $deal->forceFill(['stage_changed_at' => now(), 'phone_verified_at' => now()])->save();
        $this->audit->log('deal.created', $deal, [], ['source' => 'services_view', 'from' => 'main_site'], null);
        $suburb = $deal->suburb_id !== null ? Suburb::query()->find($deal->suburb_id) : null;
        $context = new LeadContext('services_view', $deal->suburb_id, null, null, null, null, strtoupper((string) ($suburb->state ?? 'NSW')), $agentUserId);
        $this->router->assign($agency, 'deal', $deal->id, $context);

        return $deal->refresh();
    }

    public function fullService(FullServiceMove $move): PipelineDeal
    {
        $listing = $move->listing;
        $deal = PipelineDeal::query()->create([
            'agency_id' => $move->agency_id, 'name' => $move->seller->name, 'email' => $move->seller->email, 'phone' => $move->seller->phone,
            'address' => $listing->displayAddress(), 'suburb_id' => $listing->suburb_id, 'property_type' => strtolower($listing->property_type),
            'source' => 'full_service', 'stage' => 'new', 'expected_price' => $listing->price_max ?? $listing->price_min, 'full_service_move_id' => $move->id,
            'message' => $move->seller_note,
        ]);
        $deal->forceFill(['stage_changed_at' => now()])->save();
        $this->router->deal($deal);

        return $deal->refresh();
    }

    /** The agent has been in touch: the reply clock stops. */
    public function contacted(PipelineDeal $deal, ?User $by): void
    {
        if ($deal->first_contacted_at === null) {
            $deal->forceFill(['first_contacted_at' => now()])->save();
            $this->router->replied('deal', $deal->id);
            $this->audit->log('deal.contacted', $deal, [], [], $by);
        }
    }
}
