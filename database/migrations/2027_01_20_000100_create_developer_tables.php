<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 13.1: the developer portal, apps, agency approval (OAuth code flow) and sandboxes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('developers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('business_name', 120);
            $table->string('abn', 11)->nullable();
            $table->char('country', 2);
            $table->string('website', 190)->nullable();
            $table->string('privacy_email', 190)->nullable();
            $table->string('terms_version', 20);
            $table->timestamp('terms_accepted_at');
            $table->string('status', 12)->default('active'); // active, suspended
            $table->timestamps();
        });

        Schema::create('developer_apps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('developer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description', 500);
            $table->string('website', 190)->nullable();
            $table->json('scopes');
            $table->json('redirect_uris');
            $table->string('review_status', 12)->default('none'); // none, pending, approved, declined
            $table->string('review_note', 500)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('webhook_url', 300)->nullable();
            $table->json('webhook_events')->nullable();
            $table->text('webhook_secret'); // encrypted
            $table->string('inbox_token', 32)->unique(); // the webhook tester's temporary inbox
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_reason', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('app_clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('developer_app_id')->constrained()->cascadeOnDelete();
            $table->string('environment', 8); // sandbox, live
            $table->string('client_id', 40)->unique();
            $table->string('secret_hash');
            $table->string('previous_secret_hash')->nullable(); // still works for 24 hours after a roll
            $table->timestamp('previous_expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['developer_app_id', 'environment']);
        });

        Schema::table('api_clients', function (Blueprint $table) {
            $table->foreignId('developer_app_id')->nullable()->after('portal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('granted_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('granted_at')->nullable()->after('granted_by');
            $table->unique(['agency_id', 'developer_app_id']);
        });

        Schema::create('oauth_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('developer_app_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_client_id')->constrained()->cascadeOnDelete();
            $table->string('environment', 8);
            $table->string('code_hash', 64)->unique();
            $table->string('redirect_uri', 300);
            $table->string('code_challenge', 128);
            $table->json('scopes');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('api_refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->json('scopes');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('sandbox_agencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('developer_app_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->timestamp('reset_at');
            $table->timestamps();
        });

        Schema::create('developer_inbox_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('developer_app_id')->constrained()->cascadeOnDelete();
            $table->string('method', 8);
            $table->json('headers');
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['developer_app_id', 'created_at']);
        });

        Schema::table('agencies', function (Blueprint $table) {
            $table->boolean('is_sandbox')->default(false);
        });
        Schema::table('listings', function (Blueprint $table) {
            $table->boolean('is_sandbox')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('listings', fn (Blueprint $t) => $t->dropColumn('is_sandbox'));
        Schema::table('agencies', fn (Blueprint $t) => $t->dropColumn('is_sandbox'));
        Schema::dropIfExists('developer_inbox_requests');
        Schema::dropIfExists('sandbox_agencies');
        Schema::dropIfExists('api_refresh_tokens');
        Schema::dropIfExists('oauth_codes');
        Schema::table('api_clients', function (Blueprint $table) {
            $table->dropUnique(['agency_id', 'developer_app_id']);
            $table->dropConstrainedForeignId('developer_app_id');
            $table->dropConstrainedForeignId('granted_by');
            $table->dropColumn('granted_at');
        });
        Schema::dropIfExists('app_clients');
        Schema::dropIfExists('developer_apps');
        Schema::dropIfExists('developers');
    }
};
