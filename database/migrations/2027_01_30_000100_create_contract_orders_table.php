<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 17.1: the contract of sale bundle, prepared by SoldSolo's partner conveyancing firm. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('state', 3);
            $table->unsignedInteger('price_cents');
            $table->string('partner_name', 120);
            $table->string('partner_email', 190)->nullable();
            $table->string('status', 16)->default('needs_details'); // needs_details, ordered, in_progress, ready, cancelled
            $table->json('owners')->nullable(); // names as on the title
            $table->string('title_reference', 120)->nullable();
            $table->text('notes')->nullable(); // inclusions, exclusions, anything the partner should know
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('ordered_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();
            $table->index(['listing_id', 'status']);
        });
        Schema::table('listing_reviews', function (Blueprint $table) {
            // Approved by the reviewer, waiting only for the contract bundle to arrive.
            $table->timestamp('held_for_contract_at')->nullable();
            $table->foreignId('held_by')->nullable()->constrained('users')->nullOnDelete();
        });
        if (DB::table('seller_packages')->whereNull('storefront_id')->where('slug', 'contract')->doesntExist() && DB::table('seller_packages')->whereNull('storefront_id')->exists()) {
            DB::table('seller_packages')->insert([
                'slug' => 'contract', 'name' => 'Contract of sale, prepared for you', 'storefront_id' => null,
                'summary' => 'A partner conveyancer prepares your contract and vendor documents for your state, and puts them in your vault.',
                'price_cents' => 66000, 'is_addon' => true, 'billing_note' => 'One-off, fixed price for your state',
                'features' => json_encode(['Prepared by a licensed conveyancer', 'Ready in about 5 business days', 'Your listing goes live when it is in']),
                'highlighted' => false, 'active' => true, 'sort_order' => 150, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('listing_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('held_by');
            $table->dropColumn('held_for_contract_at');
        });
        Schema::dropIfExists('contract_orders');
        DB::table('seller_packages')->whereNull('storefront_id')->where('slug', 'contract')->delete();
    }
};
