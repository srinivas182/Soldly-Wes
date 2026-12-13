<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 33.2: a website for every agent, with the agency's brand lock and approval. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->string('agent_site_lock', 8)->default('content'); // content: text and photos; layout: sections too; full: also the look
            $table->boolean('agent_site_approval')->default(true); // changes wait for a principal
        });
        Schema::table('site_pages', function (Blueprint $table) {
            $table->timestamp('review_requested_at')->nullable();
            $table->foreignId('review_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 500)->nullable(); // why a principal sent it back
        });
        Schema::table('agent_sites', function (Blueprint $table) {
            $table->string('video_url', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agent_sites', fn (Blueprint $table) => $table->dropColumn('video_url'));
        Schema::table('site_pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('review_requested_by');
            $table->dropColumn(['review_requested_at', 'review_note']);
        });
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn(['agent_site_lock', 'agent_site_approval']));
    }
};
