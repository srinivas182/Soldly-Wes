<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 72.9: "Keep my card on SRE too": the owner's yes, how sending went, and the link SRE gave back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_cards', function (Blueprint $table): void {
            $table->timestamp('sre_agreed_at')->nullable();
            $table->string('sre_status', 20)->nullable(); // sending, sent, failed
            $table->string('sre_problem', 20)->nullable(); // closed, refused
            $table->unsignedBigInteger('sre_card_id')->nullable();
            $table->text('sre_link')->nullable(); // encrypted
            $table->timestamp('sre_link_ends_at')->nullable();
            $table->unsignedSmallInteger('sre_photos')->nullable();
            $table->timestamp('sre_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('property_cards', function (Blueprint $table): void {
            $table->dropColumn(['sre_agreed_at', 'sre_status', 'sre_problem', 'sre_card_id', 'sre_link', 'sre_link_ends_at', 'sre_photos', 'sre_sent_at']);
        });
    }
};
