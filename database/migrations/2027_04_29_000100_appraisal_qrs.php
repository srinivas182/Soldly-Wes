<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 45.1: Appraisal QR codes for agents and agencies, one per place they are used, with results. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appraisal_qrs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // the agent; null: the agency's own
            $table->string('label', 80); // where it is used: "Sold sign 12 Ocean Pde"
            $table->string('code', 12)->unique();
            $table->unsignedInteger('scans')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'user_id']);
        });
        Schema::table('pipeline_deals', function (Blueprint $table): void {
            $table->foreignId('appraisal_qr_id')->nullable()->constrained('appraisal_qrs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pipeline_deals', fn (Blueprint $table) => $table->dropConstrainedForeignId('appraisal_qr_id'));
        Schema::dropIfExists('appraisal_qrs');
    }
};
