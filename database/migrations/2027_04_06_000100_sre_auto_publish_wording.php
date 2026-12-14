<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plan cards lead with "Auto-publish to socialrealestate.ai" (Sprint 38.1). Only the exact line we
 * wrote in Sprint 37.2 is replaced, so wording HQ has edited in Admin → Pricing stays as it is.
 */
return new class extends Migration
{
    private const OLD = 'Listed on socialrealestate.ai, realestate.com.au and Domain';

    private const NEW = 'Auto-publish to socialrealestate.ai, plus realestate.com.au and Domain';

    public function up(): void
    {
        $this->swap(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->swap(self::NEW, self::OLD);
    }

    private function swap(string $from, string $to): void
    {
        foreach (DB::table('agency_plans')->get(['id', 'features']) as $plan) {
            $features = json_decode((string) $plan->features, true);
            if (! is_array($features) || ! in_array($from, $features, true)) {
                continue;
            }
            $features = array_map(fn ($line) => $line === $from ? $to : $line, $features);
            DB::table('agency_plans')->where('id', $plan->id)->update(['features' => json_encode(array_values($features))]);
        }
    }
};
