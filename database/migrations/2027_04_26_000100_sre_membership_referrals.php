<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 43.3: socialrealestate.ai membership payments from people Soldly referred, as SRE reports them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sre_membership_referrals', function (Blueprint $table): void {
            $table->id();
            $table->string('event_id', 100)->unique();
            $table->string('account_id', 80);
            $table->string('referrer', 16)->nullable(); // the Soldly agency's partner code on the join link
            $table->string('plan', 80)->nullable();
            $table->integer('amount_cents'); // before GST; negative for a refund
            $table->timestamp('paid_at');
            $table->char('period', 7)->index(); // YYYY-MM, Sydney time
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sre_membership_referrals');
    }
};
