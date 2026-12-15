<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 42.7: 15-day recognition (HQ to the agency; the principal to each agent). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table): void {
            $table->boolean('recognition_on')->default(true);
        });

        Schema::create('recognitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // null: the agency's own note from HQ
            $table->string('kind', 8); // agency or agent
            $table->date('period_start');
            $table->date('period_end');
            $table->json('stats');
            $table->text('text');
            $table->text('note')->nullable(); // the principal's own line
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 8)->default('draft'); // draft or sent
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'kind', 'user_id', 'period_start']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('recognition_views', function (Blueprint $table): void {
            $table->foreignId('recognition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('seen_at');
            $table->primary(['recognition_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recognition_views');
        Schema::dropIfExists('recognitions');
        Schema::table('agencies', function (Blueprint $table): void {
            $table->dropColumn('recognition_on');
        });
    }
};
