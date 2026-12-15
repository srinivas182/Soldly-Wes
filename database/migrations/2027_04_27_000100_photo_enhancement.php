<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 44.1: AI photo enhancement (Autoenhance) with the original always kept and honest labels. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_media', function (Blueprint $table): void {
            $table->json('original_paths')->nullable(); // the photo as uploaded, kept for "Use original"
            $table->string('enhance_status', 12)->nullable(); // queued, processing, done, failed
            $table->string('enhance_mode', 8)->nullable(); // touch (no label) or change (labelled "Digitally altered")
            $table->string('enhance_image_id', 80)->nullable();
            $table->string('enhance_reference', 60)->nullable(); // the AI-credit spend, to give back on failure
            $table->string('enhance_error', 300)->nullable();
            $table->unsignedSmallInteger('enhance_checks')->default(0);
            $table->timestamp('enhanced_at')->nullable();
        });
        Schema::table('listings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('photo_enhancements_used')->default(0); // against a seller's package allowance
        });
        Schema::table('seller_packages', function (Blueprint $table): void {
            $table->unsignedSmallInteger('photo_enhancements')->default(0); // included enhanced photos per listing
        });
        // Owner default: the top Soldly package includes 20; the others none until HQ sets them.
        $top = DB::table('seller_packages')->whereNull('storefront_id')->where('is_addon', false)->where('active', true)->orderByDesc('price_cents')->value('id');
        if ($top !== null) {
            DB::table('seller_packages')->where('id', $top)->update(['photo_enhancements' => 20]);
        }
    }

    public function down(): void
    {
        Schema::table('seller_packages', fn (Blueprint $table) => $table->dropColumn('photo_enhancements'));
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn('photo_enhancements_used'));
        Schema::table('listing_media', fn (Blueprint $table) => $table->dropColumn(['original_paths', 'enhance_status', 'enhance_mode', 'enhance_image_id', 'enhance_reference', 'enhance_error', 'enhance_checks', 'enhanced_at']));
    }
};
