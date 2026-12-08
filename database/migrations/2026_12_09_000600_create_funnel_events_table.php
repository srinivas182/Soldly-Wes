<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1.6: first-party funnel analytics, with the traffic channel (including AI answer
 * engines). No third-party trackers; no IP addresses or personal details stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funnel_events', function (Blueprint $table) {
            $table->id();
            /** Hash of the session id: counts unique visits without identifying anyone. */
            $table->string('visitor', 64)->index();
            $table->string('event', 40);
            $table->string('channel', 20);
            $table->string('site', 20);
            $table->foreignId('storefront_id')->nullable()->constrained()->nullOnDelete();
            $table->string('referrer_host', 120)->nullable();
            $table->string('utm_source', 60)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['event', 'created_at']);
            $table->index(['channel', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('funnel_events');
    }
};
