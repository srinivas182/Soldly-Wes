<?php

namespace App\Domain\Leads;

use App\Domain\Agency\Models\Agency;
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
    public function __construct(private readonly LeadRouter $router, private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, email: string, phone?: string|null, message?: string|null}  $data
     */
    public function appraisalRequest(Agency $agency, PriceEstimate $estimate, array $data, ?User $user): PipelineDeal
    {
        $deal = PipelineDeal::query()->create([
            'agency_id' => $agency->id, 'name' => trim($data['name']), 'email' => mb_strtolower(trim($data['email'])), 'phone' => $data['phone'] ?? null,
            'address' => $estimate->address_label, 'suburb_id' => $estimate->suburb_id, 'property_type' => $estimate->property_type->value,
            'source' => 'appraisal_request', 'stage' => 'new', 'expected_price' => $estimate->mid, 'price_estimate_id' => $estimate->id,
            'message' => $data['message'] ?? null,
        ]);
        $deal->forceFill(['stage_changed_at' => now()])->save();
        $this->audit->log('deal.created', $deal, [], ['source' => 'appraisal_request'], $user);
        $this->router->deal($deal);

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
