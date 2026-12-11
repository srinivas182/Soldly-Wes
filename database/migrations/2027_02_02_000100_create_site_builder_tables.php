<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website builder (Sprint 19.4): pages made of sections, with a draft and a published copy,
 * version history, and per-site theme and menus. A site is "platform" (SoldSolo's own site)
 * or "storefront:<id>" (SoldSolo's storefront and each agency's).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_pages', function (Blueprint $table) {
            $table->id();
            $table->string('site', 40);
            $table->string('slug', 120)->default('');
            $table->string('title', 160);
            $table->json('draft');
            $table->json('published')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->boolean('in_menu')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['site', 'slug']);
        });

        Schema::create('site_page_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_page_id')->constrained()->cascadeOnDelete();
            $table->json('content');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['site_page_id', 'id']);
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('site', 40)->unique();
            $table->json('draft');
            $table->json('published')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_page_versions');
        Schema::dropIfExists('site_pages');
        Schema::dropIfExists('site_settings');
    }
};
