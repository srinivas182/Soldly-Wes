<?php

use App\Domain\Marketing\AgentPricing;
use Illuminate\Database\Migrations\Migration;

/**
 * Sprint 65.1, owner wording (28 Dec 2026): the plan summaries and feature lines on the pricing cards. Only lines
 * still worded as before change, so anything HQ wrote in Admin → Pricing is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AgentPricing::class)->rewordPlans();
    }

    public function down(): void
    {
        // Wording only: HQ can edit the lines in Admin → Pricing.
    }
};
