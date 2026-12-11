<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 5.2: the portal directory, sending history and portal references. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portals', function (Blueprint $table) {
            $table->string('group', 20)->default('main');               // main, commercial, business, rural, new_homes, overseas, auction, rental, marketing, new_zealand
            $table->string('directory_status', 12)->default('ready');  // ready: confirmed SoldSolo's feed; available: listed, not yet confirmed
            $table->string('connector', 20)->default('reaxml');        // rea, domain, reaxml (FTP or pull feed)
        });

        Schema::table('listing_portal_states', function (Blueprint $table) {
            $table->string('external_id')->nullable(); // the portal's own id for the ad
            $table->string('report_ref')->nullable();  // upload or processing-report id awaiting a result
        });

        Schema::create('portal_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_id')->constrained()->cascadeOnDelete();
            $table->string('action', 12);   // send, remove, report
            $table->string('outcome', 12);  // live, sending, rejected, failed, removed
            $table->text('message')->nullable();
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('reference')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['listing_id', 'portal_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_deliveries');
        Schema::table('listing_portal_states', fn (Blueprint $table) => $table->dropColumn(['external_id', 'report_ref']));
        Schema::table('portals', fn (Blueprint $table) => $table->dropColumn(['group', 'directory_status', 'connector']));
    }
};
