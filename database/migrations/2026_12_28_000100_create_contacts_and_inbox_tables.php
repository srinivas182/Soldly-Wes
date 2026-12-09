<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 6.1: contacts with consent, conversations and messages (the unified inbox). */
return new class extends Migration
{
    public function up(): void
    {
        // A contact belongs to an agency, or to a private seller (owner_user_id) for their own sale.
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('name', 160)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('mobile', 20)->nullable(); // E.164, +614…
            $table->string('kind', 12)->default('buyer'); // buyer, vendor, other
            $table->string('source', 32)->default('enquiry');
            $table->text('notes')->nullable();
            $table->timestamp('opted_out_at')->nullable(); // STOP: no messages except replies the person starts
            $table->foreignId('merged_into_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['agency_id', 'email']);
            $table->index(['agency_id', 'mobile']);
            $table->index(['owner_user_id', 'email']);
        });

        Schema::create('contact_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 20); // marketing
            $table->string('channel', 12)->nullable(); // null: every channel
            $table->string('source', 60);
            $table->string('notice_version', 20)->nullable();
            $table->timestamp('given_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->index(['contact_id', 'purpose']);
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('open'); // open, waiting (on the buyer), done, spam
            $table->string('last_channel', 12)->default('email');
            $table->string('subject', 200)->nullable();
            $table->string('reply_token', 32)->unique();
            $table->timestamp('waiting_since')->nullable(); // the buyer is waiting on us since
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('first_replied_at')->nullable();
            $table->timestamp('nudged_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status', 'last_message_at']);
            $table->index(['owner_user_id', 'status', 'last_message_at']);
            $table->index(['assigned_to', 'status']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 4); // in, out, note
            $table->string('channel', 12); // web, portal, email, sms, whatsapp, note
            $table->text('body');
            $table->string('sender_kind', 8); // contact, user, ai, system
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('enquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('sent'); // queued, sent, delivered, failed, received
            $table->string('provider_id', 120)->nullable();
            $table->string('error', 300)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
            $table->index('provider_id');
        });

        Schema::create('saved_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('title', 80);
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('contact_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source_name', 200);
            $table->string('file_path', 200);
            $table->string('status', 12)->default('preview'); // preview, done, undone
            $table->json('preview');
            $table->json('columns')->nullable();
            $table->json('summary')->nullable();
            $table->timestamp('undo_until')->nullable();
            $table->timestamps();
        });

        Schema::create('contact_import_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_import_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 10); // created, updated
            $table->json('previous')->nullable();
            $table->timestamps();
        });

        Schema::table('agencies', function (Blueprint $table) {
            $table->unsignedSmallInteger('response_target_minutes')->default(15);
        });
    }

    public function down(): void
    {
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn('response_target_minutes'));
        Schema::dropIfExists('contact_import_items');
        Schema::dropIfExists('contact_imports');
        Schema::dropIfExists('saved_replies');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('contact_consents');
        Schema::dropIfExists('contacts');
    }
};
