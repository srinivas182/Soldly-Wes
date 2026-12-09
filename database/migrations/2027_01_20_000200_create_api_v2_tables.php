<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 13.2: Listings API v2 (payload version per client, idempotent creates, partner sources). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_clients', function (Blueprint $table) {
            $table->string('api_version', 4)->default('v1'); // the webhook payloads it gets
        });
        // Apps from the developer portal (Sprint 13.1) and every client made from now on use v2.
        DB::table('api_clients')->whereNotNull('developer_app_id')->update(['api_version' => 'v2']);

        Schema::table('enquiries', function (Blueprint $table) {
            $table->string('source_detail', 120)->nullable(); // the partner's or widget's name
        });
        Schema::table('contact_consents', function (Blueprint $table) {
            $table->text('wording')->nullable(); // what the form said, for consent given on a partner's form
        });
        Schema::table('inspection_bookings', function (Blueprint $table) {
            $table->foreignId('api_client_id')->nullable()->constrained()->nullOnDelete(); // booked by a partner
        });

        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained()->cascadeOnDelete();
            $table->string('key', 80);
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('status');
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['api_client_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
        Schema::table('inspection_bookings', fn (Blueprint $t) => $t->dropConstrainedForeignId('api_client_id'));
        Schema::table('contact_consents', fn (Blueprint $t) => $t->dropColumn('wording'));
        Schema::table('enquiries', fn (Blueprint $t) => $t->dropColumn('source_detail'));
        Schema::table('api_clients', fn (Blueprint $t) => $t->dropColumn('api_version'));
    }
};
