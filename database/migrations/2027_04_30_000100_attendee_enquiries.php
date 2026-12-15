<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 45.2: each open-home or private-inspection attendee is an enquiry on the listing, credited to the agent who met them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_attendances', function (Blueprint $table): void {
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete(); // the agent who signed them in
            $table->foreignId('enquiry_id')->nullable()->constrained('enquiries')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inspection_attendances', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('enquiry_id');
            $table->dropConstrainedForeignId('registered_by');
        });
    }
};
