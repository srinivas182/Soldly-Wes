<?php

use App\Domain\Shared\Settings\Settings;
use App\Domain\Sre\SreDiscounts;
use App\Domain\Sre\SreMembership;
use Illuminate\Database\Migrations\Migration;

/**
 * Sprint 63.2, owner decisions (24 Dec 2026): socialrealestate.ai has no paid plans at launch, so the SRE
 * member discount is paused (0%), and agencies choose SRE packages on SRE, so ordering them inside Soldly
 * is switched off. HQ can switch both back on in Admin, Pricing. Skipped in tests, which set their own values.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }
        $settings = app(Settings::class);
        $settings->set('sre.agency_discount_percent', 0);
        $settings->set('sre.seller_discount_percent', 0);
        $settings->set('sre.packages_enabled', false);
        // Members on the old coupon move off it at their next invoice.
        foreach (SreMembership::query()->whereNotNull('agency_id')->get() as $membership) {
            try {
                app(SreDiscounts::class)->syncAgency($membership);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo automatically: HQ sets the discount and the package switch in Admin, Pricing.
    }
};
