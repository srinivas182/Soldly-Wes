<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 14.6 and 14.7: messages captured in demo mode, in-app notifications, and which guided
 * tours each person has finished.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_messages', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12); // email, sms, whatsapp, portal, crm, payment, calendar, feed, other
            $table->string('to', 255)->nullable();
            $table->string('subject', 255)->nullable();
            $table->text('body')->nullable();
            $table->string('host', 190)->nullable();
            $table->string('method', 8)->nullable();
            $table->string('path', 500)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->json('tours_seen')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('tours_seen'));
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('demo_messages');
    }
};
