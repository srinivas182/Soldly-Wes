<?php

namespace Tests\Feature\Inspection;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Sprint 45.3: voice notes about open-home attendees, AI-suggested rating and tags the agent confirms. */
class AttendeeVoiceNotesTest extends TestCase
{
    use RefreshDatabase;

    private User $wes;

    private InspectionAttendance $srini;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        $agency = Agency::factory()->create();
        $this->wes = User::factory()->memberOf($agency, AgencyRole::Agent)->create(['name' => 'Wes Agent']);
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'lead_agent_id' => $this->wes->id, 'status' => ListingStatus::Active]);
        $open = Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->subMinutes(5), 'ends_at' => now()->addMinutes(25)]);
        $this->srini = app(Inspections::class)->checkIn($open, ['name' => 'Srini Buyer', 'phone' => '0412 345 678'], 'host', $this->wes->id);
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

    public function test_a_voice_note_is_typed_out_added_and_suggests_a_rating_and_tags_the_agent_confirms(): void
    {
        $this->transcriber("Didn't like the price but loved the backyard. Wants a second look.");
        $this->ai->push('{"interest": "warm", "tags": ["price", "backyard", "second_look", "made_up"]}');
        $base = "/agent/inspection-attendances/{$this->srini->id}";

        $job = $this->actingAs($this->wes)->post($base.'/voice', ['audio' => UploadedFile::fake()->create('n.webm', 20, 'audio/webm')], ['Accept' => 'application/json'])->assertOk()->json('job');
        $res = $this->getJson($base.'/voice/'.$job)->assertOk()->assertJsonPath('status', 'done')
            ->assertJsonPath('suggest', ['interest' => 'warm', 'tags' => ['price', 'backyard', 'second_look']]);
        $this->assertStringContainsString('Wes: Didn\'t like the price but loved the backyard.', (string) $res->json('notes'));
        $this->assertNull($this->srini->refresh()->interest, 'only suggested until the agent confirms');

        $this->patch($base, ['interest' => 'warm', 'notes' => $this->srini->notes, 'tags' => ['price', 'backyard']])->assertRedirect();
        $this->assertSame(['price', 'backyard'], $this->srini->refresh()->tags);
        $meta = Enquiry::query()->sole()->meta;
        $this->assertSame(['warm', ['price', 'backyard']], [$meta['interest'], $meta['tags']]);
        $this->assertStringContainsString('loved the backyard', (string) $meta['notes']);
    }

    public function test_only_the_agent_who_recorded_it_gets_the_result_and_unknown_tags_are_refused(): void
    {
        $this->transcriber('Keen.');
        $base = "/agent/inspection-attendances/{$this->srini->id}";
        $job = $this->actingAs($this->wes)->post($base.'/voice', ['audio' => UploadedFile::fake()->create('n.webm', 20, 'audio/webm')], ['Accept' => 'application/json'])->json('job');
        $other = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Agent)->create();
        $this->actingAs($other)->getJson($base.'/voice/'.$job)->assertNotFound();
        $this->actingAs($this->wes)->patchJson($base, ['tags' => ['schools']])->assertUnprocessable();
    }

    public function test_without_voice_switched_on_people_are_asked_to_type(): void
    {
        $this->actingAs($this->wes)->postJson("/agent/inspection-attendances/{$this->srini->id}/voice", ['audio' => UploadedFile::fake()->create('n.webm', 20, 'audio/webm')])
            ->assertUnprocessable()->assertJsonPath('errors.audio.0', 'Voice notes aren’t switched on yet. Type the note instead.');
    }
}
