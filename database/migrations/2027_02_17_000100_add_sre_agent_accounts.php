<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 31.3: socialrealestate.ai accounts Soldly creates for agents, only with their consent, and
 * kept in step with their Soldly profile.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sre_memberships', function (Blueprint $table) {
            $table->timestamp('consented_at')->nullable(); // the agent said yes to creating it
            $table->json('shared')->nullable(); // which details were shared with SRE
            $table->boolean('created_by_soldly')->default(false);
            $table->timestamp('profile_synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sre_memberships', fn (Blueprint $table) => $table->dropColumn(['consented_at', 'shared', 'created_by_soldly', 'profile_synced_at']));
    }
};
