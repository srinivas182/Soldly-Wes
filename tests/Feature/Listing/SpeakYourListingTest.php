<?php

namespace Tests\Feature\Listing;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** Sprint 44.2: type or speak the listing; the AI version uses only those words and the facts, and flags claims to check. */
class SpeakYourListingTest extends TestCase
{
    use RefreshDatabase;

    private FakeAiClient $ai;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        $this->seller = User::factory()->create();
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'category' => PropertyCategory::Residential, 'bedrooms' => 3, 'headline' => null, 'description' => null]);
    }

    private function url(string $path): string
    {
        return "/seller/listings/{$this->listing->public_id}/{$path}";
    }

    private function transcriber(?string $text): void
    {
        $this->app->instance(Transcriber::class, new class($text) implements Transcriber
        {
            public function __construct(private ?string $text) {}

            public function available(): bool
            {
                return true;
            }

            public function start(string $audio, string $mime, string $name): string
            {
                return $name;
            }

            public function result(string $job): ?string
            {
                return $this->text;
            }
        });
    }

    public function test_own_words_go_to_the_ai_and_unsupported_claims_come_back_to_check(): void
    {
        $this->ai->push((string) json_encode([
            'headlines' => ['Sunny three-bedroom home with harbour glimpses'],
            'description' => 'A sunny home the owners have loved for twenty years, with glimpses of the harbour from the deck.',
            'to_confirm' => ['glimpses of the harbour', 'new kitchen in 2024'],
        ]));
        $res = $this->actingAs($this->seller)->postJson($this->url('ai/write'), ['tone' => 'warm', 'own_words' => 'We have loved it for twenty years. You can see the harbour from the deck. New kitchen in 2024.'])->assertOk();

        $res->assertJsonPath('draft.to_confirm', ['glimpses of the harbour', 'new kitchen in 2024']);
        $ask = (string) $this->ai->calls[0]['content'][0]['text'];
        $this->assertStringContainsString("THE SELLER'S OWN WORDS", $ask);
        $this->assertStringContainsString('see the harbour from the deck', $ask);
        $this->assertNull($this->listing->refresh()->description, 'nothing is saved until used');
    }

    public function test_without_own_words_nothing_changes(): void
    {
        $this->ai->push((string) json_encode(['headlines' => ['Three bedrooms'], 'description' => 'A three-bedroom home.', 'to_confirm' => ['made up']]));
        $this->actingAs($this->seller)->postJson($this->url('ai/write'), ['tone' => 'warm'])->assertOk()->assertJsonPath('draft.to_confirm', []);
        $this->assertStringNotContainsString('OWN WORDS', (string) $this->ai->calls[0]['content'][0]['text']);
    }

    public function test_speaking_is_typed_out_for_the_person_who_recorded_it_only(): void
    {
        $this->actingAs($this->seller)->postJson($this->url('ai/voice'), ['audio' => UploadedFile::fake()->create('a.webm', 20, 'audio/webm')])
            ->assertUnprocessable()->assertJsonPath('errors.audio.0', 'Speaking isn’t switched on yet. Please type instead.');

        $this->transcriber('We love the big backyard and the quiet street.');
        $job = $this->actingAs($this->seller)->postJson($this->url('ai/voice'), ['audio' => UploadedFile::fake()->create('a.webm', 20, 'audio/webm')])->assertOk()->json('job');
        $this->assertStringStartsWith('listing-'.$this->listing->public_id, $job);

        $other = User::factory()->create();
        $this->actingAs($other)->getJson($this->url('ai/voice/'.$job))->assertForbidden();
        $this->actingAs($this->seller)->getJson($this->url('ai/voice/'.$job))->assertOk()->assertJsonPath('status', 'done')->assertJsonPath('text', 'We love the big backyard and the quiet street.');
        $this->actingAs($this->seller)->getJson($this->url('ai/voice/'.$job))->assertNotFound(); // used once
    }

    public function test_still_working_is_reported(): void
    {
        $this->transcriber(null);
        $job = $this->actingAs($this->seller)->postJson($this->url('ai/voice'), ['audio' => UploadedFile::fake()->create('a.webm', 20, 'audio/webm')])->json('job');
        $this->actingAs($this->seller)->getJson($this->url('ai/voice/'.$job))->assertOk()->assertJsonPath('status', 'working');
    }
}
