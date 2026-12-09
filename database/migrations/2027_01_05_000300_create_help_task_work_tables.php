<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 10.3: doing the work: messages, checklist, suggested times, urgent approval, signboards and disputes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('help_tasks', function (Blueprint $table) {
            $table->json('checklist')->nullable();
            $table->timestamp('seller_approved_at')->nullable();
            $table->timestamp('first_offered_at')->nullable();
            $table->string('stage', 20)->nullable(); // signboard: install, remove
            $table->foreignId('parent_id')->nullable()->constrained('help_tasks')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('help_task_offers', function (Blueprint $table) {
            $table->timestamp('suggested_for')->nullable();
        });
        Schema::create('help_task_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('side', 10); // seller, agency, soldly
            $table->text('body');
            $table->timestamps();
            $table->index(['help_task_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_task_messages');
        Schema::table('help_task_offers', fn (Blueprint $table) => $table->dropColumn('suggested_for'));
        Schema::table('help_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn(['checklist', 'seller_approved_at', 'first_offered_at', 'stage']);
        });
    }
};
