<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 13.3: scheduled feeds for websites and systems that can't call the API. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_feeds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('format', 8); // reaxml, juwai, json
            $table->json('filters'); // statuses, categories, office_ids, include_sold
            $table->string('schedule', 10); // every15, hourly, daily
            $table->string('delivery', 6); // pull, sftp, ftps
            $table->text('settings')->nullable(); // encrypted: host, port, username, password, directory, zip_images
            $table->string('pull_token', 48)->unique();
            $table->string('status', 10)->default('active'); // active, paused, failing
            $table->unsignedSmallInteger('failures')->default(0);
            $table->string('latest_path')->nullable(); // the last file built, served at the pull address
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'next_run_at']);
        });

        Schema::create('scheduled_feed_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheduled_feed_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('listings')->default(0);
            $table->unsignedInteger('changed')->default(0);
            $table->json('problems')->nullable(); // listings left out, with the reason
            $table->string('result', 8)->default('running'); // running, ok, failed
            $table->string('message', 500)->nullable();
            $table->unsignedInteger('bytes')->default(0);
            $table->index(['scheduled_feed_id', 'started_at']);
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->decimal('aud_usd', 10, 6); // 1 AUD in US dollars (Reserve Bank of Australia)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('scheduled_feed_runs');
        Schema::dropIfExists('scheduled_feeds');
    }
};
