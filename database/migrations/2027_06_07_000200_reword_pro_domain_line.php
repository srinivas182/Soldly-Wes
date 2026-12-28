<?php

use App\Domain\Marketing\AgentPricing;
use Illuminate\Database\Migrations\Migration;

/**
 * Sprint 65.3: the website editor works on every plan, so Pro's line names only what Pro adds (your own domain).
 * Only lines still worded as before change.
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
