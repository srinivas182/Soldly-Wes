<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->string('aggregate_type', 32);
            $table->unsignedBigInteger('aggregate_id');
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type', 48);
            $table->json('payload')->nullable();
            $table->unsignedInteger('version');
            $table->timestamp('occurred_at');

            $table->unique(['aggregate_type', 'aggregate_id', 'version']);
            $table->index(['agency_id', 'id']);
            $table->index('occurred_at');
        });

        Schema::create('outbox_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outbox_event_id')->constrained()->cascadeOnDelete();
            $table->string('consumer', 48);
            $table->string('aggregate_key', 64);
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->text('last_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['outbox_event_id', 'consumer']);
            $table->index(['status', 'available_at', 'id']);
            $table->index(['consumer', 'aggregate_key', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_deliveries');
        Schema::dropIfExists('outbox_events');
    }
};
