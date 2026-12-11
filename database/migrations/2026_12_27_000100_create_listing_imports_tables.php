<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 5.5: Switch to SoldSolo (importing listings from another CRM's REAXML). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source_name', 200);
            $table->string('file_path', 200);
            $table->string('status', 12)->default('preview'); // preview, importing, done, failed, undone
            $table->json('preview');
            $table->json('agent_map')->nullable();
            $table->json('summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('undo_until')->nullable();
            $table->timestamps();
        });

        Schema::create('listing_import_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_import_id')->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('unique_id', 64);
            $table->string('action', 10); // created, updated
            $table->json('previous')->nullable(); // attributes before an update, for undo
            $table->unsignedSmallInteger('photos_expected')->default(0);
            $table->unsignedSmallInteger('photos_done')->default(0);
            $table->unsignedSmallInteger('photos_failed')->default(0);
            $table->timestamps();
            $table->index(['listing_import_id', 'listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_import_items');
        Schema::dropIfExists('listing_imports');
    }
};
