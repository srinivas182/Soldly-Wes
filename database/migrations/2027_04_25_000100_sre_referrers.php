<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 43.2: socialrealestate.ai members as Soldly referral partners, created through SRE's API client. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            $table->string('sre_account_id', 80)->nullable()->unique(); // kind "sre": the member's SRE account
            $table->string('name', 120)->nullable();
            $table->string('email', 190)->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->string('consent_version', 20)->nullable();
        });

        // SRE's existing API client may now create referral links for its members.
        $portal = DB::table('portals')->where('connector', 'sre')->value('id');
        if ($portal !== null) {
            foreach (DB::table('api_clients')->whereNull('agency_id')->where('portal_id', $portal)->get(['id', 'scopes']) as $c) {
                $scopes = json_decode((string) $c->scopes, true) ?: [];
                if (! in_array('referrers', $scopes, true)) {
                    $scopes[] = 'referrers';
                    DB::table('api_clients')->where('id', $c->id)->update(['scopes' => json_encode(array_values($scopes))]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            $table->dropUnique(['sre_account_id']);
            $table->dropColumn(['sre_account_id', 'name', 'email', 'consented_at', 'consent_version']);
        });
    }
};
