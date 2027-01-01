<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 72.3: appliances ("things") of a Property Card, and the home's features, hot water, power and plan.
 * Price and serial number are encrypted; a receipt is an encrypted file.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_card_things', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('property_card_id')->constrained('property_cards')->cascadeOnDelete();
            $table->foreignId('property_card_room_id')->nullable()->constrained('property_card_rooms')->nullOnDelete();
            $table->string('name', 80);
            $table->string('brand', 80)->nullable();
            $table->string('model', 80)->nullable();
            $table->string('power', 20)->nullable();
            $table->text('price')->nullable(); // encrypted
            $table->date('bought_on')->nullable(); // the month
            $table->date('warranty_until')->nullable();
            $table->text('serial')->nullable(); // encrypted
            $table->ulid('receipt_file_id')->nullable();
            $table->boolean('stays')->default(true);
            $table->ulid('pin_file_id')->nullable();
            $table->decimal('pin_x', 5, 4)->nullable();
            $table->decimal('pin_y', 5, 4)->nullable();
            $table->timestamps();
            $table->index(['property_card_id', 'property_card_room_id']);
        });
        Schema::table('property_cards', function (Blueprint $table): void {
            $table->json('features')->nullable();
            $table->string('hot_water', 40)->nullable();
            $table->json('power')->nullable();
            $table->string('plan', 10)->nullable();
        });
        Schema::table('property_card_files', function (Blueprint $table): void {
            $table->string('mime', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_card_things');
        Schema::table('property_cards', fn (Blueprint $t) => $t->dropColumn(['features', 'hot_water', 'power', 'plan']));
        Schema::table('property_card_files', fn (Blueprint $t) => $t->dropColumn('mime'));
    }
};
