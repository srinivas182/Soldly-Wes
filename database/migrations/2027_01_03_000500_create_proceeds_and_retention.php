<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 8.5: the seller's net proceeds inputs, where an issue date came from (the seller, or read
 * by AI for the seller to check), (results are always recalculated), and a marker
 * for vault files deleted under the retention rule (Sprint 8 decision 10: documents on listings
 * that never sold are deleted two years after they close; the hashes stay).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proceeds_estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('inputs');
            $table->timestamps();
        });

        Schema::table('document_versions', function (Blueprint $table) {
            $table->timestamp('file_deleted_at')->nullable()->after('scan_result');
            $table->string('issued_on_source', 10)->nullable()->after('issued_on'); // seller, ai
        });
    }

    public function down(): void
    {
        Schema::table('document_versions', function (Blueprint $table) {
            $table->dropColumn(['file_deleted_at', 'issued_on_source']);
        });
        Schema::dropIfExists('proceeds_estimates');
    }
};
