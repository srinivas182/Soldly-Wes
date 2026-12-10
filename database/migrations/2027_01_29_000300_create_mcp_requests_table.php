<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 16.3: AI assistant (MCP) tool calls, counted for usage. No query text is kept. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_requests', function (Blueprint $table) {
            $table->id();
            $table->string('tool', 40);
            $table->string('client', 60);
            $table->unsignedSmallInteger('results')->default(0);
            $table->boolean('ok')->default(true);
            $table->boolean('enquiry_sent')->default(false);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_requests');
    }
};
