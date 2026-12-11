<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 12.3: the template marketplace. Designers apply, build and submit templates; SoldSolo
 * reviews them; agencies add free ones and buy paid ones; designers are paid through Stripe
 * Connect; agencies rate what they use. SoldSolo's own library designs are added here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('template_designers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('business_name', 120);
            $table->string('abn', 20)->nullable();
            $table->string('website', 300)->nullable();
            $table->text('about')->nullable();
            $table->string('status', 12)->default('applied'); // applied, approved, rejected, suspended
            $table->unsignedTinyInteger('share_percent')->default(70);
            $table->string('stripe_account_id', 64)->nullable()->unique();
            $table->string('stripe_status', 12)->default('none'); // none, pending, active, restricted
            $table->boolean('payouts_enabled')->default(false);
            $table->string('reason', 400)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::table('marketing_templates', function (Blueprint $table) {
            $table->foreign('designer_id')->references('id')->on('template_designers')->nullOnDelete();
            $table->string('review_note', 400)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('published_at')->nullable();
        });

        Schema::create('template_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketing_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_designer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('gst_cents')->default(0);
            $table->unsignedInteger('designer_cents')->default(0);
            $table->string('status', 12)->default('pending'); // pending, paid, refunded
            $table->string('stripe_session_id', 120)->nullable()->unique();
            $table->string('stripe_payment_intent', 120)->nullable();
            $table->string('invoice_number', 32)->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'marketing_template_id']);
        });

        Schema::create('template_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketing_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('comment', 500)->nullable();
            $table->timestamps();
            $table->unique(['marketing_template_id', 'agency_id']);
        });

        // SoldSolo's library: free designs agencies add from "Library".
        $now = now();
        $library = [
            ['brochure', 'Coastal', 'Light and open: a big photo, then the story, in your accent colour.', ['preset' => 'photo_led', 'slots' => ['description', 'features', 'floor_plan'], 'colours' => ['band' => 'accent']]],
            ['brochure', 'Feature first', 'Leads with the features list for buyers who scan.', ['preset' => 'classic', 'slots' => ['features', 'photos', 'description', 'floor_plan']]],
            ['brochure', 'One page', 'Everything on a single page, photos in a strip.', ['preset' => 'compact', 'slots' => ['description', 'photos']]],
            ['window_card', 'Gallery', 'A wide photo across the top, details below.', ['preset' => 'hero_top', 'slots' => ['description', 'features', 'qr']]],
            ['window_card', 'Agent card', 'The agent up front, for agents known in the street.', ['preset' => 'hero_left', 'slots' => ['agent', 'qr', 'features'], 'colours' => ['band' => 'secondary']]],
            ['sign', 'Clean board', 'One big photo and the QR code, nothing else.', ['preset' => 'standard', 'slots' => ['qr']]],
            ['social', 'Full bleed', 'The photo fills the post, with a see-through panel.', ['preset' => 'photo', 'slots' => ['price', 'facts', 'logo']]],
            ['social', 'Accent panel', 'The panel in your accent colour.', ['preset' => 'panel', 'colours' => ['background' => 'accent']]],
            ['postcard', 'Neighbour note', 'A friendlier just-sold message.', ['preset' => 'classic', 'text' => ['cta_sold' => 'We just sold on your street. Curious what yours is worth? Scan for a free estimate.']]],
            ['dl_flyer', 'Open home', 'Inviting the street in, with the agent on the back.', ['preset' => 'classic', 'slots' => ['price', 'agent', 'qr'], 'text' => ['cta_listed' => 'Come to the open home. Scan for times and every photo.']]],
            ['email', 'Story', 'The description first, then the agent.', ['preset' => 'simple', 'slots' => ['description', 'price', 'facts', 'agent']]],
        ];
        foreach ($library as [$kind, $name, $description, $layout]) {
            DB::table('marketing_templates')->insert([
                'owner' => 'soldly', 'kind' => $kind, 'name' => $name, 'description' => $description, 'style' => 'SoldSolo library',
                'layout' => json_encode($layout), 'status' => 'published', 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('marketing_templates')->where('owner', 'soldly')->whereNull('key')->delete();
        Schema::dropIfExists('template_reviews');
        Schema::dropIfExists('template_purchases');
        Schema::table('marketing_templates', function (Blueprint $table) {
            $table->dropForeign(['designer_id']);
            $table->dropColumn(['review_note', 'submitted_at', 'published_at']);
        });
        Schema::dropIfExists('template_designers');
    }
};
