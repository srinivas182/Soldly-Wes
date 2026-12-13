<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How an agency shares appraisal requests sent to the agency rather than a named agent
 * (Sprint 29.6): by its lead rules (default), first to claim, or always one named agent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->string('appraisal_sharing', 10)->default('rules');
            $table->foreignId('appraisal_agent_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('pipeline_deals', function (Blueprint $table) {
            // First to claim: the agency's lead rules take over if nobody has claimed it by then.
            $table->timestamp('claim_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pipeline_deals', function (Blueprint $table) {
            $table->dropColumn('claim_until');
        });
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('appraisal_agent_id');
            $table->dropColumn('appraisal_sharing');
        });
    }
};
