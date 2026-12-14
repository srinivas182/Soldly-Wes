<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Shared\Consent\Consent;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 35.6: an agent's services and fees behind a verified mobile, as a verified seller lead. */
class AgentServicesTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    private Agency $agency;

    private AgentProfile $sam;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test',
            'soldly.domains.platform' => 'localhost', 'messaging.twilio.account_sid' => '']);
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW', 'slug' => 'manly-nsw-2095']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour', 'show_on_main_site' => true]);
        $user = User::factory()->create(['name' => 'Sam Reid']);
        $this->agency->memberships()->create(['user_id' => $user->id, 'role' => 'agent', 'status' => 'active', 'joined_at' => now()]);
        $this->sam = AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'user_id' => $user->id, 'slug' => 'sam-reid', 'title' => 'Sales agent',
            'show_on_storefront' => true, 'services' => [['name' => 'Full service', 'price' => '2.2% incl. GST', 'includes' => ['Photos', 'Open homes']]]]);
        $this->url = app(AgentDirectory::class)->path($this->sam);
    }

    /** Ask for a code; returns the code from the email fallback. */
    private function askForCode(array $overrides = []): string
    {
        $code = '';
        Event::listen(MessageSending::class, function (MessageSending $e) use (&$code): void {
            preg_match('/code is (\d{6})/', (string) $e->message->getTextBody(), $m);
            $code = $m[1] ?? $code;
        });
        $this->from(self::MAIN.$this->url)->post(self::MAIN.$this->url.'/services/code', [...['name' => 'Olivia Chen', 'email' => 'olivia@example.com',
            'phone' => '0412 345 678', 'place' => 'Manly 2095', 'consent' => true], ...$overrides])->assertRedirect(self::MAIN.$this->url)->assertSessionHas('services_code', 'email');

        return $code;
    }

    public function test_services_stay_hidden_until_the_seller_confirms_the_code(): void
    {
        $this->get(self::MAIN.$this->url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('services.available', true)->where('services.lines', null));
        $this->assertStringNotContainsString('2.2% incl. GST', (string) $this->get(self::MAIN.$this->url)->getContent());

        $code = $this->askForCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->post(self::MAIN.$this->url.'/services/verify', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertSame(0, PipelineDeal::query()->count());

        $this->post(self::MAIN.$this->url.'/services/verify', ['code' => $code])->assertSessionHasNoErrors();
        $this->get(self::MAIN.$this->url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('services.lines.0.price', '2.2% incl. GST')->where('services.lines.0.includes.1', 'Open homes'));
    }

    public function test_the_agent_gets_a_verified_seller_lead_and_consent_is_recorded(): void
    {
        $code = $this->askForCode();
        $this->post(self::MAIN.$this->url.'/services/verify', ['code' => $code]);

        $deal = PipelineDeal::query()->sole();
        $this->assertSame('services_view', $deal->source);
        $this->assertSame($this->agency->id, $deal->agency_id);
        $this->assertSame($this->sam->user_id, $deal->agent_id);
        $this->assertNotNull($deal->phone_verified_at);
        $this->assertSame('+61412345678', $deal->phone);
        $this->assertNotNull($deal->suburb_id);
        $this->assertTrue(Consent::query()->where('purpose', 'agent_services')->exists());

        // Coming back for a new code within 30 days updates the same lead.
        $code = $this->askForCode();
        $this->post(self::MAIN.$this->url.'/services/verify', ['code' => $code]);
        $this->assertSame(1, PipelineDeal::query()->count());
    }

    public function test_details_and_consent_are_required_and_codes_are_tied_to_the_agent(): void
    {
        $this->post(self::MAIN.$this->url.'/services/code', ['name' => 'X', 'email' => 'x@example.com', 'phone' => '0412 345 678', 'place' => 'Manly'])
            ->assertSessionHasErrors('consent');
        $this->post(self::MAIN.$this->url.'/services/code', ['name' => 'X', 'email' => 'x@example.com', 'phone' => '02 9999 0000', 'place' => 'Manly', 'consent' => true])
            ->assertSessionHasErrors('phone');
        $this->post(self::MAIN.$this->url.'/services/verify', ['code' => '123456'])->assertSessionHasErrors('code');

        // A code asked for on one agent does not unlock another.
        $code = $this->askForCode();
        $other = AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'user_id' => User::factory()->create()->id, 'slug' => 'other',
            'show_on_storefront' => true, 'services' => [['name' => 'Sale', 'price' => '2%', 'includes' => []]]]);
        $this->agency->memberships()->create(['user_id' => $other->user_id, 'role' => 'agent', 'status' => 'active', 'joined_at' => now()]);
        $this->post(self::MAIN.app(AgentDirectory::class)->path($other).'/services/verify', ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_agents_without_services_show_no_form(): void
    {
        $this->sam->forceFill(['services' => null])->save();
        $this->get(self::MAIN.$this->url)->assertInertia(fn (AssertableInertia $page) => $page->where('services.available', false));
        $this->post(self::MAIN.$this->url.'/services/code', ['name' => 'X'])->assertNotFound();
    }

    public function test_the_agent_edits_their_services_in_their_back_office(): void
    {
        $agent = User::query()->findOrFail($this->sam->user_id);
        $this->actingAs($agent)->get('/agent/services')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/services')->where('lines.0.name', 'Full service')->where('profileUrl', $this->url));
        $this->actingAs($agent)->put('/agent/services', ['lines' => [
            ['name' => 'Full service', 'price' => '1.9% incl. GST', 'includes' => "Photos\n\nOpen homes\nAuction"],
            ['name' => 'Fixed fee', 'price' => '$9,900', 'includes' => ''],
        ], 'note' => 'Fees include GST.'])->assertSessionHasNoErrors();
        $this->sam->refresh();
        $this->assertSame(['Photos', 'Open homes', 'Auction'], $this->sam->services[0]['includes']);
        $this->assertSame('$9,900', $this->sam->services[1]['price']);
        $this->assertSame('Fees include GST.', $this->sam->services_note);
        $this->assertDatabaseHas('audit_logs', ['event' => 'agent.services_saved']);

        $this->actingAs($agent)->put('/agent/services', ['lines' => [['name' => '', 'price' => '']]])->assertSessionHasErrors(['lines.0.name', 'lines.0.price']);
    }
}
