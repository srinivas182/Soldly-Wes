<?php

use App\Domain\Marketing\AgentPricing;
use Illuminate\Database\Migrations\Migration;

/** Starter, Pro and Network become $50 for the agency plus a price per agent (Sprint 37.2). */
return new class extends Migration
{
    public function up(): void
    {
        app(AgentPricing::class)->apply(); // a fresh install has no plans yet: the seeder adds them
    }

    public function down(): void
    {
        // Prices are edited in Admin → Pricing; nothing to undo automatically.
    }
};
