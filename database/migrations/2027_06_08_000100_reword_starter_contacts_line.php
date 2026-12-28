<?php

use App\Domain\Marketing\AgentPricing;
use Illuminate\Database\Migrations\Migration;

/** Sprint 66.1 (owner, 28 Dec 2026): "Contacts, seller pipeline and a daily call list". Only lines still worded as before change. */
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
