<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 63.1: "Connect Soldly" from socialrealestate.ai. A partner app connection can be for one agent
 * (the listings they lead) as well as for a whole agency, and full reads are limited per connection.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_clients', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // set: only this agent's listings
            $table->timestamp('full_sync_at')->nullable(); // the last full read (status=all from the start)
            $table->timestamp('resync_requested_at')->nullable(); // the agency pressed "Send everything again"
            $table->dropUnique(['agency_id', 'developer_app_id']);
        });
        Schema::table('api_refresh_tokens', function (Blueprint $table) {
            // The answer to a used refresh token, encrypted, so a partner that lost it can ask again for a minute.
            $table->text('replay_body')->nullable();
        });
        // One agency connection per app, and one per agent per app.
        DB::statement('create unique index api_clients_app_agency_unique on api_clients (agency_id, developer_app_id) where user_id is null');
        DB::statement('create unique index api_clients_app_agent_unique on api_clients (agency_id, developer_app_id, user_id) where user_id is not null');
    }

    public function down(): void
    {
        DB::statement('drop index if exists api_clients_app_agency_unique');
        DB::statement('drop index if exists api_clients_app_agent_unique');
        DB::table('api_clients')->whereNotNull('user_id')->whereNotNull('developer_app_id')->delete();
        Schema::table('api_refresh_tokens', fn (Blueprint $table) => $table->dropColumn('replay_body'));
        Schema::table('api_clients', function (Blueprint $table) {
            $table->unique(['agency_id', 'developer_app_id']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['full_sync_at', 'resync_requested_at']);
        });
    }
};
