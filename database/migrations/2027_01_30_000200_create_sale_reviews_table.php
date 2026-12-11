<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 17.2: verified results (the first price guide is kept) and reviews of verified sales. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            // The price guide when the listing first went live, for "sale price against the first price guide".
            $table->unsignedBigInteger('first_price_min')->nullable();
            $table->unsignedBigInteger('first_price_max')->nullable();
        });
        DB::table('listings')->whereNotNull('listed_at')->update(['first_price_min' => DB::raw('price_min'), 'first_price_max' => DB::raw('price_max')]);

        Schema::create('sale_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete(); // null: reviews of SoldSolo (private sales)
            $table->string('role', 10); // seller or buyer
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 190);
            $table->string('name', 120);
            $table->string('status', 12)->default('requested'); // requested, live, removed
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('text')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('report_reason', 500)->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->string('removed_reason', 500)->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['sale_id', 'role']);
            $table->index(['agency_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_reviews');
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn(['first_price_min', 'first_price_max']));
    }
};
