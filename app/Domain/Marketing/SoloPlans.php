<?php

namespace App\Domain\Marketing;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Showcase\HouseOffer;

/**
 * Plans for licensed agents who trade in their own name (Sprint 69.1, owner 29 Dec 2026). One person: their own
 * website, contacts and listings, with no team, offices or private-sale packages. These are the starting defaults,
 * added once by migration; after that the plans live in Admin → Pricing like every other plan.
 */
class SoloPlans
{
    /** slug => [name, monthly cents, summary, features, highlighted, AI credits a month] */
    public const PLANS = [
        'solo-start' => ['Solo Start', 6900, 'Your own website, contacts and listings in one place.', [
            'Your own website on a :brand web address',
            'Website builder with ready-made designs',
            'Contacts, seller pipeline and a daily call list',
            'AI listing studio and online agency agreements',
            'Publish to your own realestate.com.au and Domain accounts',
            'Enquiries, inspections and offers in one place',
        ], false, 100],
        'solo-pro' => ['Solo Pro', 11900, 'More marketing and follow-up to win more listings.', [
            'Everything in Solo Start',
            'Follow-up plans and newsletters',
            'Create and run paid ads (ad spend not included)',
            'AI lead summaries',
            'Automatic weekly vendor reports',
            'Use your own domain name',
        ], true, 300],
        'solo-max' => ['Solo Max', 16900, 'Everything a busy solo agent needs, with AI on every listing.', [
            'Everything in Solo Pro',
            'An AI phone line for each listing',
            'CRM sync with Rex, VaultRE, AgentBox and MRI Eagle',
            'Priority support',
        ], false, 600],
    ];

    /** Tools and plan features each solo plan leaves out by default (Admin → Agent tools can change them). */
    public const TOOLS_OFF = [
        'solo-start' => ['plans', 'newsletters', 'goals', 'briefs', 'ads', 'crm', 'projects', 'api'],
        'solo-pro' => ['goals', 'crm', 'projects', 'api'],
        'solo-max' => ['goals', 'projects', 'api'],
    ];

    /** Pro-level features the higher solo plans include, alongside the agency Pro and Network plans. */
    public const WITH_OWN_DOMAIN = ['solo-pro', 'solo-max'];

    public const WITH_VENDOR_REPORTS = ['solo-pro', 'solo-max'];

    public const WITH_PHONE_LINE = ['solo-max'];

    /** The cheapest solo plan's monthly price, or the default when HQ has none switched on. */
    public static function fromCents(): int
    {
        $from = AgencyPlan::query()->forSolo()->purchasable()->min('monthly_price_cents');

        return is_numeric($from) ? (int) $from : min(array_map(fn (array $p) => $p[1], self::PLANS));
    }

    /** What the seller pays for the cheapest paid package HQ sells (GST included, as on the package cards), or null. */
    public static function sellerFromCents(): ?int
    {
        $paid = array_filter(app(HouseOffer::class)->packages(), fn (array $p) => (int) ($p['price_cents'] ?? 0) > 0);

        return $paid === [] ? null : min(array_map(fn (array $p) => (int) ($p['charge_cents'] ?? $p['price_cents']), $paid));
    }
}
