<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 34.1: moving an agency from MRI (or any CRM) to Soldly. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('source', 16); // vaultre, eagle, mantis, rex, agentbox, other
            $table->string('source_name', 80)->nullable(); // for "other"
            $table->date('old_system_ends_on')->nullable();
            $table->string('status', 12)->default('moving'); // moving, done
            $table->json('checklist')->nullable(); // item => date ticked
            $table->timestamp('went_live_at')->nullable();
            $table->json('go_live_report')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreignId('agent_id')->nullable()->after('owner_user_id')->constrained('users')->nullOnDelete(); // the agent who looks after them
            $table->string('phone', 20)->nullable()->after('mobile'); // another number (home or work)
            $table->string('address', 255)->nullable()->after('phone');
            $table->json('tags')->nullable()->after('kind');
            $table->timestamp('first_contact_at')->nullable(); // when the old system first had them
        });

        Schema::table('listing_imports', function (Blueprint $table) {
            $table->boolean('with_history')->default(true); // sold and leased listings come in as history
        });
        Schema::table('listing_import_items', function (Blueprint $table) {
            $table->boolean('history')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('listing_import_items', fn (Blueprint $table) => $table->dropColumn('history'));
        Schema::table('listing_imports', fn (Blueprint $table) => $table->dropColumn('with_history'));
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_id');
            $table->dropColumn(['phone', 'address', 'tags', 'first_contact_at']);
        });
        Schema::dropIfExists('agency_moves');
    }
};
