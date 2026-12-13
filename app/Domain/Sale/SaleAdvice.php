<?php

namespace App\Domain\Sale;

use App\Domain\Contact\Phone;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Pdf\TextReport;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Models\SaleParty;
use App\Support\Brand;

/**
 * The sale advice: the agreed terms from the accepted offer, the parties and the property, ready
 * for a conveyancer to put into the contract without retyping from emails.
 */
class SaleAdvice
{
    /**
     * @return array<string, string|null>
     */
    public function fields(Sale $sale): array
    {
        $listing = $sale->listing;
        $version = $sale->version;
        $parties = SaleParty::query()->where('sale_id', $sale->id)->whereNull('revoked_at')->get();
        $seller = $parties->firstWhere('side', 'seller');
        $buyerSide = $parties->firstWhere('side', 'buyer');

        return [
            'Property' => $listing->displayAddress(),
            'Property type' => ucfirst(str_replace('_', ' ', $listing->property_type)),
            'Seller' => $listing->seller->name ?? ($listing->agency_id !== null ? 'Vendor of an agency listing' : null),
            'Selling agency' => $listing->agency_id !== null ? (string) $listing->agency?->name : 'Private sale through '.Brand::name(),
            'Buyer' => $version instanceof OfferVersion && $version->buyer_names !== null && $version->buyer_names !== [] ? implode(', ', $version->buyer_names) : $sale->buyer?->displayName(),
            'Buyer contact' => implode(' · ', array_filter([$sale->buyer?->email, Phone::display($sale->buyer?->mobile)])), // 0412 345 678, not +61 (Sprint 26.3)
            'Price' => $sale->priceText(),
            'Deposit' => $version?->depositText(),
            'Settlement' => $version?->settlement_days !== null ? $version->settlement_days.' days' : null,
            'Conditions' => $version?->conditionsText(),
            'Inclusions' => $version?->inclusions,
            'Exclusions' => $version?->exclusions,
            "Seller's conveyancer" => $seller?->label(),
            "Buyer's conveyancer" => $buyerSide?->label() ?? $version?->conveyancer,
            'Offer accepted' => TextReport::when($sale->created_at),
        ];
    }

    public function pdf(Sale $sale): string
    {
        $report = new TextReport('Sale advice');
        $report->title('Sale advice')->line('From the offer accepted on '.Brand::name().'. Check every detail against the contract.', 9)->gap();
        foreach ($this->fields($sale) as $label => $value) {
            $report->field($label, $value);
        }
        $report->gap()->line(Brand::name().' never holds deposits or asks for bank details. Confirm payment instructions by phone with the conveyancer.', 8);

        return $report->output();
    }
}
