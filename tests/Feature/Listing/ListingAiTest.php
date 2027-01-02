<?php

namespace Tests\Feature\Listing;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\BedrockClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\ListingFacts;
use App\Domain\Ai\NoAiClient;
use App\Domain\Ai\WordingChecks;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Media\MediaLibrary;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Listing\Studio\ListingStudio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ListingAiTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Storage::fake('local');
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'email' => 'kate@example.test', 'phone' => '0412 345 678']);
        $this->listing = Listing::factory()->create([
            'agency_id' => null, 'seller_id' => $this->seller->id, 'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'state' => 'NSW',
            'street_number' => '12', 'street_name' => 'Harbour Street', 'suburb_name' => 'Manly', 'postcode' => '2095',
            'bedrooms' => 3, 'bathrooms' => 2, 'features' => ['dishwasher'], 'headline' => null, 'description' => null,
            'price_mode' => 'hidden', 'show_price' => false, 'price_display' => 'Contact seller', 'sale_method' => SaleMethod::PrivateTreaty,
        ]);
    }

    private function url(string $path): string
    {
        return "/seller/listings/{$this->listing->public_id}/{$path}";
    }

    private function addPhoto(): void
    {
        $img = imagecreatetruecolor(1600, 1200);
        ob_start();
        imagejpeg($img);
        app(MediaLibrary::class)->add($this->listing, UploadedFile::fake()->createWithContent('p.jpg', (string) ob_get_clean()), MediaType::Photo, $this->seller);
    }

    public function test_bedrock_requests_are_signed_for_sydney_and_use_the_australian_profile(): void
    {
        Http::fake(['bedrock-runtime.ap-southeast-2.amazonaws.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => '{"ok":true}']],
            'usage' => ['input_tokens' => 12, 'output_tokens' => 3],
        ])]);
        $client = new BedrockClient('ap-southeast-2', 'AKID', 'SECRET');

        $result = $client->complete('au.anthropic.claude-haiku-4-5-20251001-v1:0', 'Rules', [
            ['type' => 'image', 'media_type' => 'image/jpeg', 'data' => 'AAAA'],
            ['type' => 'text', 'text' => 'Hello'],
        ], 200);

        $this->assertSame(['ok' => true], $result->json());
        $this->assertSame(12, $result->inputTokens);
        Http::assertSent(function (HttpRequest $r) {
            $body = json_decode($r->body(), true);

            return $r->url() === 'https://bedrock-runtime.ap-southeast-2.amazonaws.com/model/au.anthropic.claude-haiku-4-5-20251001-v1%3A0/invoke'
                && str_contains($r->header('authorization')[0] ?? '', '/ap-southeast-2/bedrock/aws4_request')
                && $body['anthropic_version'] === 'bedrock-2023-05-31'
                && $body['system'] === 'Rules'
                && $body['messages'][0]['content'][0]['source']['data'] === 'AAAA';
        });
    }

    public function test_bedrock_errors_become_plain_messages(): void
    {
        Http::fake(['*' => Http::response('', 429)]);
        $this->expectExceptionMessage('The AI writer is busy. Please try again in a minute.');
        (new BedrockClient('ap-southeast-2', 'AKID', 'SECRET'))->complete('m', 's', [['type' => 'text', 'text' => 'x']]);
    }

    public function test_facts_never_include_the_seller_and_respect_a_hidden_address(): void
    {
        $facts = app(ListingFacts::class)->for($this->listing);
        $this->assertSame('12 Harbour Street', $facts['street']);
        $this->assertSame(['Dishwasher'], $facts['features']);
        $this->assertArrayNotHasKey('price shown to buyers', $facts); // the price is hidden
        $flat = json_encode($facts);
        foreach (['Kate', 'kate@example.test', '0412'] as $private) {
            $this->assertStringNotContainsString($private, (string) $flat);
        }

        $this->listing->forceFill(['display_street_address' => false])->save();
        $this->assertSame('Harbour Street', app(ListingFacts::class)->for($this->listing)['street']);
    }

    public function test_wording_checks(): void
    {
        $checks = app(WordingChecks::class);
        $this->assertSame([], $checks->check('Three bedrooms, two bathrooms and a sunny deck close to the beach.'));
        $keys = array_column($checks->check('The best home in Manly, perfect for young families! Call 0412 345 678. Offers over $1.2m', $this->listing), 'key');
        $this->assertSame(['contact', 'claims', 'who', 'price'], $keys);
        $this->assertSame(['who'], array_column($checks->check('Sorry, no kids.'), 'key'));
    }

    public function test_features_seen_in_photos_are_used_only_once_confirmed(): void
    {
        $this->addPhoto();
        $this->ai->push('Here you go: {"features": ["swimming_pool", "dishwasher", "spaceship"], "highlights": ["Stone benchtops", "timber floors"]}');

        $this->actingAs($this->seller)->postJson($this->url('ai/photos'))->assertOk()
            ->assertJsonPath('new', ['Swimming pool', 'stone benchtops', 'timber floors'])
            ->assertJsonCount(3, 'listing.ai.suggestions');

        // A photo was sent, with the allowed list; the cheaper model does this job.
        $call = $this->ai->calls[0];
        $this->assertSame(config('ai.models.checker'), $call['model']);
        $this->assertSame('image', $call['content'][0]['type']);
        $this->assertSame(['dishwasher'], $this->listing->refresh()->features); // nothing used yet

        $suggestions = DB::table('listing_photo_suggestions')->pluck('id', 'label');
        $this->actingAs($this->seller)->postJson($this->url('ai/suggestions/'.$suggestions['Swimming pool']), ['confirmed' => true])->assertOk();
        $this->actingAs($this->seller)->postJson($this->url('ai/suggestions/'.$suggestions['stone benchtops']), ['confirmed' => true])->assertOk();
        $this->actingAs($this->seller)->postJson($this->url('ai/suggestions/'.$suggestions['timber floors']), ['confirmed' => false])->assertOk();

        $this->listing->refresh();
        $this->assertSame(['dishwasher', 'swimming_pool'], $this->listing->features);
        $this->assertSame(['stone benchtops'], $this->listing->highlights);
        $this->assertSame(['stone benchtops'], app(ListingFacts::class)->for($this->listing)['details seen in photos and confirmed by the seller']);
    }

    public function test_the_writer_drafts_from_facts_and_nothing_is_saved_until_used(): void
    {
        $this->ai->push(json_encode([
            'headlines' => ['Light-filled family home near the beach.', str_repeat('Too long ', 12), 'Three bedrooms in Manly'],
            'description' => "A bright three-bedroom house.\n\n\n\nThe best kitchen in Manly.",
        ]));

        $response = $this->actingAs($this->seller)->postJson($this->url('ai/write'), ['tone' => 'warm'])->assertOk();
        $response->assertJsonPath('draft.headlines', ['Light-filled family home near the beach', 'Three bedrooms in Manly'])
            ->assertJsonPath('draft.description', "A bright three-bedroom house.\n\nThe best kitchen in Manly.")
            ->assertJsonPath('draft.issues.0.key', 'claims')
            ->assertJsonPath('listing.ai.used', 1);

        $call = $this->ai->calls[0];
        $this->assertSame(config('ai.models.writer'), $call['model']);
        $this->assertStringContainsString('Use only the facts given', $call['system']);
        $this->assertStringContainsString('"bedrooms": 3', $call['content'][0]['text']);
        $this->assertStringNotContainsString('kate@example.test', $call['content'][0]['text']);
        $this->assertNull($this->listing->refresh()->headline);

        // The seller uses one headline as written and edits the description.
        $this->actingAs($this->seller)->patchJson("/seller/listings/{$this->listing->public_id}", ['headline' => 'Three bedrooms in Manly', 'ai_fields' => ['headline']])->assertOk()
            ->assertJsonPath('listing.ai.assisted.headline', 'ai');
        $this->actingAs($this->seller)->patchJson("/seller/listings/{$this->listing->public_id}", ['description' => 'A bright house.', 'ai_fields' => ['description']])->assertOk();
        $this->actingAs($this->seller)->patchJson("/seller/listings/{$this->listing->public_id}", ['description' => 'A bright house, freshly painted.'])->assertOk()
            ->assertJsonPath('listing.ai.assisted', ['headline' => 'ai', 'description' => 'edited']);
        $this->assertSame(['headline' => 'ai', 'description' => 'edited'], ListingStudio::assisted($this->listing->refresh()));
    }

    public function test_the_writer_reads_the_photos_and_documents_and_asks_to_confirm_what_it_took_from_them(): void
    {
        // Sprint 71.2 (Wes's minutes, 31 Dec 2026): photos and documents go with the facts.
        $this->addPhoto();
        app(MediaLibrary::class)->add($this->listing, UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\nbuilding report"), MediaType::Document, $this->seller, 'private', 'building_report');
        $this->ai->push(json_encode([
            'headlines' => ['Three bedrooms with a stone kitchen'],
            'description' => 'A three-bedroom house with stone benchtops.',
            'to_confirm' => ['stone benchtops', 'new roof in 2024'],
        ]));

        $this->actingAs($this->seller)->postJson($this->url('ai/write'), ['tone' => 'warm'])->assertOk()
            ->assertJsonPath('draft.to_confirm', ['stone benchtops', 'new roof in 2024']);

        $content = $this->ai->calls[0]['content'];
        $types = array_column($content, 'type');
        $this->assertContains('image', $types);
        $this->assertContains('document', $types);
        $this->assertSame('application/pdf', collect($content)->firstWhere('type', 'document')['media_type']);
        $this->assertStringStartsWith('Photo 1', $content[0]['text']);
        $this->assertStringContainsString('Document (building report)', collect($content)->firstWhere(fn ($b) => $b['type'] === 'text' && str_starts_with($b['text'], 'Document'))['text']);
        $this->assertStringContainsString('PHOTOS AND DOCUMENTS', end($content)['text']);
    }

    public function test_draft_my_listing_fills_everything_from_the_photos_for_the_seller_to_check(): void
    {
        // Sprint 74 (Wes, 2 Jan 2027): add photos, one tap, the listing is drafted and saved.
        $this->listing->forceFill(['car_spaces' => null])->save();
        $this->addPhoto();
        $this->addPhoto();
        $this->ai->push(json_encode([
            'headlines' => ['Light-filled family living with a stone kitchen.', 'Open-plan living opening to the deck', str_repeat('x', 90)],
            'description' => "A bright three-bedroom house.\n\nThe kitchen has stone benchtops.",
            'features' => ['deck', 'not-a-feature'],
            'highlights' => ['Stone Benchtops', 'timber floors'],
            'rooms' => [['photo' => 1, 'room' => 'living'], ['photo' => 2, 'room' => 'exterior'], ['photo' => 9, 'room' => 'kitchen']],
            'cover' => 2,
            'bedrooms' => 4, 'bathrooms' => 2, 'car_spaces' => 1,
            'to_confirm' => ['stone benchtops'],
        ]));
        $photos = $this->listing->media()->orderBy('position')->pluck('id')->all();

        $response = $this->actingAs($this->seller)->postJson($this->url('ai/draft'), [])->assertOk()
            ->assertJsonPath('draft.headlines', ['Light-filled family living with a stone kitchen', 'Open-plan living opening to the deck'])
            ->assertJsonPath('draft.to_confirm', ['1 car space (counted from the photos)', 'stone benchtops'])
            ->assertJsonPath('listing.values.headline', 'Light-filled family living with a stone kitchen');
        $this->assertEqualsCanonicalizing(['headline', 'description', 'features', 'car_spaces', 'rooms', 'cover'], $response->json('draft.filled'));
        $this->assertCount(2, $response->json('media'));

        $listing = $this->listing->refresh();
        $this->assertSame("A bright three-bedroom house.\n\nThe kitchen has stone benchtops.", $listing->description);
        $this->assertSame(['dishwasher', 'deck'], $listing->features);
        $this->assertSame(['stone benchtops', 'timber floors'], $listing->highlights);
        $this->assertSame(3, $listing->bedrooms); // the seller's own count is never replaced
        $this->assertSame(1, $listing->car_spaces);
        $this->assertSame('ai', ListingStudio::assisted($listing)['description']);
        $order = $listing->media()->orderBy('position')->get();
        $this->assertSame([$photos[1], $photos[0]], $order->pluck('id')->all()); // the cover photo first
        $this->assertSame(['exterior', 'living'], $order->pluck('room')->all());
        $this->assertStringContainsString('DRAFT THE WHOLE LISTING FROM THE PHOTOS', end($this->ai->calls[0]['content'])['text']);
        $this->assertDatabaseHas('listing_ai_generations', ['listing_id' => $listing->id, 'kind' => 'draft_listing']);
        $this->assertStringContainsString('never the furniture, decor', $this->ai->calls[0]['system']);
    }

    public function test_things_taken_from_the_photos_are_kept_or_removed_in_one_tap_and_changes_can_be_asked_for(): void
    {
        $this->listing->forceFill(['car_spaces' => null])->save();
        $this->addPhoto();
        $this->ai->push(json_encode([
            'headlines' => ['Bright home with a deck'], 'description' => 'A bright home with a deck and a pool.',
            'highlights' => ['pool'], 'car_spaces' => 2, 'to_confirm' => ['pool', 'deck'],
        ]));
        $this->actingAs($this->seller)->postJson($this->url('ai/draft'), [])->assertOk()
            ->assertJsonPath('listing.ai.draft.to_confirm', ['2 car spaces (counted from the photos)', 'pool', 'deck']);

        // Keep: ticked off, nothing else changes.
        $this->actingAs($this->seller)->postJson($this->url('ai/draft/check'), ['phrase' => 'deck', 'keep' => true])->assertOk()
            ->assertJsonPath('listing.ai.draft.to_confirm', ['2 car spaces (counted from the photos)', 'pool']);
        // Remove a count: the number is cleared, no AI needed.
        $this->actingAs($this->seller)->postJson($this->url('ai/draft/check'), ['phrase' => '2 car spaces (counted from the photos)', 'keep' => false])->assertOk();
        $this->assertNull($this->listing->refresh()->car_spaces);
        // Remove anything else: out of the highlights and the text is rewritten without it.
        $this->ai->push(json_encode(['headline' => 'Bright home with a deck', 'description' => 'A bright home with a deck.']));
        $this->actingAs($this->seller)->postJson($this->url('ai/draft/check'), ['phrase' => 'pool', 'keep' => false])->assertOk()
            ->assertJsonPath('listing.ai.draft.to_confirm', [])
            ->assertJsonPath('listing.values.description', 'A bright home with a deck.');
        $this->assertSame([], $this->listing->refresh()->highlights);
        $this->assertStringContainsString('Remove every mention of "pool"', end($this->ai->calls[1]['content'])['text']);
        $this->actingAs($this->seller)->postJson($this->url('ai/draft/check'), ['phrase' => 'not on the list', 'keep' => true])->assertNotFound();

        // Ask for a change in their own words.
        $this->ai->push(json_encode(['headline' => 'Sunny deck living', 'description' => 'A warm, sunny home with a deck.']));
        $this->actingAs($this->seller)->postJson($this->url('ai/draft/change'), ['instruction' => 'Warmer'])->assertOk()
            ->assertJsonPath('listing.values.headline', 'Sunny deck living')
            ->assertJsonPath('listing.ai.assisted.description', 'ai');
        $this->assertStringContainsString('THE SELLER ASKS: Warmer', end($this->ai->calls[2]['content'])['text']);

        // A reply in the "headlines" list format is read too; a headline that is too long keeps the current one.
        $this->ai->push(json_encode(['headlines' => ['Sunny deck living by the sea'], 'description' => 'Shorter.']));
        $this->actingAs($this->seller)->postJson($this->url('ai/draft/change'), ['instruction' => 'Shorter'])->assertOk()
            ->assertJsonPath('listing.values.headline', 'Sunny deck living by the sea');
        $this->ai->push(json_encode(['headline' => str_repeat('x', 90), 'description' => 'More about the kitchen.']));
        $this->actingAs($this->seller)->postJson($this->url('ai/draft/change'), ['instruction' => 'More about the kitchen'])->assertOk()
            ->assertJsonPath('listing.values.headline', 'Sunny deck living by the sea')
            ->assertJsonPath('listing.values.description', 'More about the kitchen.');
    }

    public function test_the_things_to_check_are_kept_to_five_counts_first(): void
    {
        $this->listing->forceFill(['car_spaces' => null])->save();
        $this->addPhoto();
        $this->ai->push(json_encode([
            'headlines' => ['Bright home'], 'description' => 'A bright home.', 'car_spaces' => 1,
            'to_confirm' => ['deck', 'stone benchtops', 'timber floors', 'ducted air', 'skylight', 'pool'],
        ]));
        $this->actingAs($this->seller)->postJson($this->url('ai/draft'), [])->assertOk()
            ->assertJsonPath('draft.to_confirm', ['1 car space (counted from the photos)', 'deck', 'stone benchtops', 'timber floors', 'ducted air']);
    }

    public function test_draft_my_listing_needs_photos(): void
    {
        $this->actingAs($this->seller)->postJson($this->url('ai/draft'), [])->assertStatus(422)
            ->assertJsonPath('errors.ai.0', 'Add some photos first, then the AI can draft your listing from them.');
        $this->assertSame([], $this->ai->calls);
    }

    public function test_quick_changes_rewrite_the_current_description(): void
    {
        $this->listing->forceFill(['description' => 'My own notes about the house.'])->save();
        $this->ai->push('{"headlines":["Short and sweet"],"description":"Shorter."}');

        $this->actingAs($this->seller)->postJson($this->url('ai/write'), ['tone' => 'straightforward', 'change' => 'shorter'])->assertOk();

        $text = $this->ai->calls[0]['content'][0]['text'];
        $this->assertStringContainsString('Make it shorter', $text);
        $this->assertStringContainsString('My own notes about the house.', $text);
        $this->assertStringContainsString('straightforward', $text);
    }

    public function test_fair_use_limit_unreadable_replies_and_ai_switched_off(): void
    {
        config(['ai.per_listing_limit' => 1]);
        $this->ai->push('not json')->push('still not json'); // Jan 2: one more try before giving up
        $this->actingAs($this->seller)->postJson($this->url('ai/write'), ['tone' => 'warm'])->assertStatus(422)
            ->assertJsonPath('errors.ai.0', 'The AI reply could not be read. Please try again.');

        $this->ai->push('{"headlines":["Home"],"description":"Text."}');
        $this->actingAs($this->seller)->postJson($this->url('ai/write'), ['tone' => 'warm'])->assertOk(); // failures do not count
        $this->actingAs($this->seller)->postJson($this->url('ai/write'), ['tone' => 'warm'])->assertStatus(422)
            ->assertJsonPath('errors.ai.0', 'You have used all 1 AI requests for this listing. You can still edit the text yourself.');

        $this->app->forgetInstance(AiClient::class);
        $this->app->instance(AiClient::class, new NoAiClient);
        $other = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id]);
        $this->actingAs($this->seller)->get("/seller/listings/{$other->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page->where('listing.ai.available', false));
        $this->actingAs($this->seller)->postJson("/seller/listings/{$other->public_id}/ai/write", ['tone' => 'warm'])->assertStatus(422);
    }

    /** Jan 2 observation: "The AI reply could not be read" when the description had real line breaks, or the first reply was cut short. */
    public function test_a_description_with_real_line_breaks_is_read_and_a_cut_reply_is_tried_again(): void
    {
        $this->ai->push("{\"headlines\": [\"Light and space in Manly\"], \"description\": \"A bright home.\n\nThree bedrooms with built-in robes.\tA deck.\"}");
        $this->actingAs($this->seller)->postJson($this->url('ai/write'), ['tone' => 'warm'])->assertOk()
            ->assertJsonPath('draft.description', "A bright home.\n\nThree bedrooms with built-in robes.\tA deck.");

        $this->ai->push('{"headlines": ["Light and space in Manly"], "description": "A bright home with')->push('{"headlines":["Second try"],"description":"It worked."}');
        $this->actingAs($this->seller)->postJson($this->url('ai/write'), ['tone' => 'warm'])->assertOk()->assertJsonPath('draft.headlines', ['Second try']);
    }

    public function test_wording_issues_join_the_approval_pre_checks(): void
    {
        $this->listing->forceFill(['headline' => 'Perfect for couples', 'description' => 'Best value in Manly.'])->save();
        $check = collect(app(ListingChecks::class)->run($this->listing))->firstWhere('key', 'wording');

        $this->assertFalse($check['passed']);
        $this->assertSame('Check: "Perfect", "Perfect for couples"', $check['detail']);
    }
}
