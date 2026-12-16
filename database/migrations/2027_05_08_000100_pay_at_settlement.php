<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 48.3: pay at settlement through Property.Credit or CampaignAgent, connected by HQ and by each agency. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_later_partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete(); // null: Soldly's own packages (HQ)
            $table->string('partner', 20); // property_credit or campaignagent
            $table->boolean('enabled')->default(false);
            $table->text('integration_key')->nullable(); // encrypted; the key the partner issued
            $table->string('application_url', 500); // the partner's application page for vendors
            $table->string('fee_note', 255); // the cost in the partner's own words
            $table->string('notify_email', 190); // where approvals, sales and withdrawals are reported
            $table->timestamps();
            $table->unique(['agency_id', 'partner']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->string('pay_later_partner', 20)->nullable();
            $table->string('pay_later_status', 12)->nullable(); // awaiting, approved, declined
            $table->string('pay_later_reference', 80)->nullable();
            $table->timestamp('pay_later_notified_at')->nullable(); // the partner was told of the sale or withdrawal
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['pay_later_partner', 'pay_later_status', 'pay_later_reference', 'pay_later_notified_at']));
        Schema::dropIfExists('pay_later_partners');
    }
};
