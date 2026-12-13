<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 33.1: every agent's contacts, touches and who to call today. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->boolean('private')->default(false)->after('agent_id'); // the agent's own: hidden from the rest of the team, never from principals
            $table->index(['agency_id', 'agent_id']);
        });
        Schema::table('agencies', function (Blueprint $table) {
            $table->string('contact_sharing', 8)->default('team'); // team: everyone sees shared contacts; own: agents see their own
        });
        Schema::create('contact_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10); // call, sms, email, meeting, note
            $table->string('outcome', 20)->nullable(); // answered, left_message, no_answer, booked, not_interested, wrong_number
            $table->text('body')->nullable();
            $table->timestamp('happened_at');
            $table->timestamps();
            $table->index(['contact_id', 'happened_at']);
            $table->index(['user_id', 'happened_at']);
        });
        Schema::table('contact_imports', function (Blueprint $table) {
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete(); // an agent's own import: contacts are theirs
        });
    }

    public function down(): void
    {
        Schema::table('contact_imports', fn (Blueprint $table) => $table->dropConstrainedForeignId('agent_id'));
        Schema::dropIfExists('contact_activities');
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn('contact_sharing'));
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropIndex(['agency_id', 'agent_id']);
            $table->dropColumn('private');
        });
    }
};
