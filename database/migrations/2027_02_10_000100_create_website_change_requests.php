<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paid website change requests (Sprint 30.4): an agency asks for a change, HQ quotes it, the agency
 * pays upfront, HQ does it. A finished change can be offered to other agencies as an add-on they
 * buy themselves; buying one opens a paid request for HQ to switch it on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_addons', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 80);
            $table->string('summary', 300);
            $table->unsignedInteger('price_cents');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('website_change_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->text('details');
            $table->string('page', 160)->nullable();
            $table->string('screenshot_path')->nullable();
            $table->boolean('urgent')->default(false);
            // requested, quoted, paid, in_progress, done, declined, cancelled
            $table->string('status', 12)->default('requested')->index();
            $table->unsignedInteger('quote_cents')->nullable();
            $table->unsignedSmallInteger('quote_days')->nullable();
            $table->string('quote_note', 500)->nullable();
            $table->timestamp('quoted_at')->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->string('done_note', 500)->nullable();
            // The add-on this request installs (bought from the list), or the add-on made from it.
            $table->foreignId('website_addon_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('website_addons', function (Blueprint $table) {
            $table->foreignId('made_from_request_id')->nullable()->constrained('website_change_requests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('website_addons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('made_from_request_id');
        });
        Schema::dropIfExists('website_change_requests');
        Schema::dropIfExists('website_addons');
    }
};
