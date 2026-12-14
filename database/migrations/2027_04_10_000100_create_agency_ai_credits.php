<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Soldly AI credits (Sprint 39.1): one balance per agency (not the personal reward credits of Sprint 35.2) for the copilot, the website bot and the
 * phone line. A top-up adds credits; each use takes one, from the month's included credits first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_ai_credits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // topup, use, alert
            $table->integer('credits'); // + for a top-up, 1 for a use
            $table->boolean('from_included')->default(false); // a use taken from the month's included credits
            $table->string('source', 20)->nullable(); // copilot, website_bot, phone; for alerts: 80 or 100
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 80)->nullable();
            $table->string('period', 7); // YYYY-MM, Sydney time
            $table->unsignedInteger('price_cents')->nullable(); // a top-up's price before GST
            $table->string('stripe_invoice_item', 80)->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'period', 'kind']);
        });

        // Copilot top-ups this month carry over as credits, less what was used beyond the allowance.
        $period = now('Australia/Sydney')->format('Y-m');
        foreach (DB::table('copilot_topups')->where('period', $period)->get() as $t) {
            DB::table('agency_ai_credits')->insert([
                'agency_id' => $t->agency_id, 'kind' => 'topup', 'credits' => (int) $t->requests, 'source' => 'copilot', 'user_id' => $t->bought_by,
                'reference' => 'copilot-topup:'.$t->id, 'period' => $period, 'price_cents' => (int) $t->price_cents, 'stripe_invoice_item' => $t->stripe_invoice_item,
                'created_at' => $t->created_at, 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_ai_credits');
    }
};
