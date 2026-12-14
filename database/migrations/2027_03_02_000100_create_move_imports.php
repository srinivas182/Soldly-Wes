<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Bring your data": import from any system's own export, in three screens (Sprint 34.2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('move_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('vendor', 30);
            $table->string('status', 12)->default('preview'); // preview, importing, done, failed, undone
            $table->json('files');      // what each file was recognised as
            $table->json('preview');    // counts, samples, "check these"
            $table->json('summary')->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->json('contact_import_ids')->nullable();
            $table->foreignId('listing_import_id')->nullable()->constrained('listing_imports')->nullOnDelete();
            $table->timestamp('undo_until')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'created_at']);
        });

        // Column names each old system uses, learned from every agency's corrections (names only, never data).
        Schema::create('import_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('vendor', 30);
            $table->string('kind', 10); // contacts, listings, notes
            $table->string('header', 120);
            $table->string('field', 30)->nullable(); // null: "skip this column"
            $table->unsignedInteger('uses')->default(1);
            $table->timestamps();
            $table->unique(['vendor', 'kind', 'header']);
        });

        Schema::table('contact_activities', function (Blueprint $table): void {
            $table->foreignId('move_import_id')->nullable()->constrained('move_imports')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contact_activities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('move_import_id');
        });
        Schema::dropIfExists('import_templates');
        Schema::dropIfExists('move_imports');
    }
};
