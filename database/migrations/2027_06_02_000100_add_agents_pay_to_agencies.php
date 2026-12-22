<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 53.6 (owner, 22 Dec 2026): chosen at sign-up, who pays for the agents who join: the agency, on its bill,
 * or each agent with their own card. The principal can still change any one agent on the Team page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table): void {
            $table->string('agents_pay', 10)->default('agency');
        });
    }

    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $table): void {
            $table->dropColumn('agents_pay');
        });
    }
};
