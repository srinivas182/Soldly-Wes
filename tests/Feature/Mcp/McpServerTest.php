<?php

namespace Tests\Feature\Mcp;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Mcp\Models\McpRequest;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Sprint 16.3: SoldSolo homes in ChatGPT, Claude and other AI assistants. */
class McpServerTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private string $session = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'phone' => '0412 000 111', 'email' => 'kate@example.com']);
    }

    private function home(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Sale,
            'street_number' => '7', 'street_name' => 'Elm Court', 'suburb_name' => 'Seaview', 'state' => 'NSW', 'postcode' => '2999', 'property_type' => 'house',
            'bedrooms' => 4, 'bathrooms' => 2, 'display_street_address' => true, 'price_min' => 1150000, 'price_max' => 1250000, 'price_display' => '$1.15m - $1.25m',
            'features' => ['swimming_pool', 'solar_panels'], 'headline' => 'Family home with water views', 'listed_at' => now(), ...$attributes]);
    }

    /** @param  array<string, mixed>  $params */
    private function rpc(string $method, array $params = [], int $id = 1, array $headers = []): TestResponse
    {
        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params],
            [...($this->session !== '' ? ['Mcp-Session-Id' => $this->session] : []), ...$headers]);
    }

    /** @param  array<string, mixed>  $args */
    private function tool(string $name, array $args): TestResponse
    {
        return $this->rpc('tools/call', ['name' => $name, 'arguments' => $args]);
    }

    private function connect(string $client = 'ChatGPT'): void
    {
        $r = $this->rpc('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => $client, 'version' => '1']])->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-06-18')->assertJsonPath('result.serverInfo.name', 'soldly')->assertJsonPath('result.capabilities.tools.listChanged', false);
        $this->session = (string) $r->headers->get('Mcp-Session-Id');
        $this->assertNotSame('', $this->session);
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], ['Mcp-Session-Id' => $this->session])->assertStatus(202);
    }

    public function test_the_handshake_and_tool_list(): void
    {
        $this->connect();
        $tools = $this->rpc('tools/list')->assertOk()->json('result.tools');
        $this->assertSame(['search_homes', 'get_home', 'inspection_times', 'send_enquiry'], array_column($tools, 'name'));
        $this->assertTrue($tools[0]['annotations']['readOnlyHint']);
        $this->assertFalse($tools[3]['annotations']['readOnlyHint']);
        $this->rpc('ping')->assertJsonPath('result', []);
        $this->rpc('resources/list')->assertJsonPath('error.code', -32601);
        $this->rpc('initialize', ['protocolVersion' => '1999-01-01', 'clientInfo' => ['name' => 'Old']])->assertJsonPath('result.protocolVersion', '2025-06-18');
        $this->get('/mcp')->assertStatus(405);
        $this->call('POST', '/mcp', [], [], [], ['CONTENT_TYPE' => 'application/json'], 'not json')->assertStatus(400)->assertJsonPath('error.code', -32700);
    }

    public function test_search_finds_live_homes_including_private_sales_with_tagged_links(): void
    {
        $home = $this->home();
        $this->home(['suburb_name' => 'Hillside', 'postcode' => '2998', 'features' => []]);
        $this->home(['status' => ListingStatus::Sold]);
        $this->home(['status' => ListingStatus::Draft]);
        $this->home(['bedrooms' => 2, 'price_min' => 600000, 'price_max' => 650000]);
        $this->connect('claude-ai');

        $result = $this->tool('search_homes', ['suburb' => 'seaview', 'bedrooms' => 3, 'max_price' => 1200000, 'features' => ['pool', 'Solar panels'], 'private_sale_only' => true])->assertOk()
            ->assertJsonPath('result.isError', false)->json('result');
        $this->assertSame(1, $result['structuredContent']['total']);
        $found = $result['structuredContent']['homes'][0];
        $this->assertSame($home->public_id, $found['home_id']);
        $this->assertTrue($found['private_sale']);
        $this->assertStringContainsString('utm_source=claude.ai&utm_medium=ai_assistant', $found['url']);
        $this->assertStringNotContainsString('0412', (string) json_encode($result)); // never the seller's number
        $this->assertStringContainsString('7 Elm Court', $result['content'][0]['text']);

        $this->assertSame(0, $this->tool('search_homes', ['suburb' => 'Seaview', 'features' => ['tennis court']])->json('result.structuredContent.total'));
        $this->assertSame(2, $this->tool('search_homes', ['suburb' => '2999', 'words' => 'water views'])->json('result.structuredContent.total'));
        $this->assertSame(0, $this->tool('search_homes', ['listing' => 'rent', 'suburb' => 'Seaview'])->json('result.structuredContent.total'));
        $this->assertSame(1, $this->tool('search_homes', ['property_type' => 'houses', 'min_price' => 1000000, 'state' => 'nsw', 'suburb' => 'Hillside'])->json('result.structuredContent.total'));

        $this->assertSame(5, McpRequest::query()->where('tool', 'search_homes')->where('client', 'claude-ai')->count());
        $this->assertSame(2, McpRequest::query()->where('results', 0)->count());
    }

    public function test_a_home_and_its_open_homes(): void
    {
        $home = $this->home();
        $at = now()->addDays(3)->setTime(10, 0);
        Inspection::query()->create(['listing_id' => $home->id, 'type' => InspectionType::OpenHome, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30)]);
        $this->connect();

        $data = $this->tool('get_home', ['home_id' => 'https://soldly.test/property/seaview-nsw-2999-'.strtolower($home->public_id).'?x=1'])->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $this->assertSame($home->public_id, $data['home_id']);
        $this->assertSame(['Swimming pool', 'Solar panels'], $data['features']);
        $this->assertCount(1, $data['open_homes']);
        $this->assertStringContainsString('utm_source=chatgpt.com', $data['url']);

        $this->tool('inspection_times', ['home_id' => $home->public_id])->assertJsonPath('result.structuredContent.open_homes.0.starts_at', $at->toIso8601String())
            ->assertSee('Open homes for 7 Elm Court', false);
        $this->tool('get_home', ['home_id' => 'nope'])->assertJsonPath('result.isError', true)->assertSee('No live home has that id', false);
        $sold = $this->home(['status' => ListingStatus::Sold]);
        $this->tool('get_home', ['home_id' => $sold->public_id])->assertJsonPath('result.isError', true);
    }

    public function test_an_enquiry_is_only_sent_after_the_buyer_confirms_and_reaches_the_inbox(): void
    {
        $home = $this->home();
        $this->connect();
        $args = ['home_id' => $home->public_id, 'name' => 'Bella Buyer', 'email' => 'bella@example.com', 'message' => 'Is the pool heated?', 'wants_documents' => true];

        $preview = $this->tool('send_enquiry', $args)->assertJsonPath('result.structuredContent.sent', false)->json('result.structuredContent');
        $this->assertStringContainsString('Is the pool heated?', $preview['preview']);
        $this->assertSame(0, Enquiry::acrossAgencies()->count());

        // Details changed after the buyer saw them: refused.
        $this->tool('send_enquiry', [...$args, 'message' => 'Something else', 'confirm_token' => $preview['confirm_token']])->assertJsonPath('result.isError', true);
        $this->assertSame(0, Enquiry::acrossAgencies()->count());

        $preview = $this->tool('send_enquiry', $args)->json('result.structuredContent');
        $this->tool('send_enquiry', [...$args, 'confirm_token' => $preview['confirm_token']])->assertJsonPath('result.structuredContent.sent', true);
        $enquiry = Enquiry::acrossAgencies()->sole();
        $this->assertSame(EnquirySource::AiAssistant, $enquiry->source);
        $this->assertSame('Is the pool heated?', $enquiry->message);
        $this->assertStringStartsWith('ChatGPT via ', (string) $enquiry->source_detail);
        $this->assertTrue((bool) McpRequest::query()->where('enquiry_sent', true)->exists());

        // A token works once.
        $this->tool('send_enquiry', [...$args, 'confirm_token' => $preview['confirm_token']])->assertJsonPath('result.isError', true);
        $this->tool('send_enquiry', [...$args, 'email' => 'not-an-email'])->assertJsonPath('result.isError', true);
    }

    public function test_enquiries_are_rate_limited(): void
    {
        $home = $this->home();
        $this->connect();
        $args = ['home_id' => $home->public_id, 'name' => 'Bella Buyer', 'email' => 'bella@example.com', 'message' => 'Hello'];
        for ($i = 0; $i < 5; $i++) {
            $token = $this->tool('send_enquiry', [...$args, 'message' => "Hello {$i}"])->json('result.structuredContent.confirm_token');
            $this->tool('send_enquiry', [...$args, 'message' => "Hello {$i}", 'confirm_token' => $token])->assertJsonPath('result.structuredContent.sent', true);
        }
        $token = $this->tool('send_enquiry', $args)->json('result.structuredContent.confirm_token');
        $this->tool('send_enquiry', [...$args, 'confirm_token' => $token])->assertJsonPath('result.isError', true)->assertSee('Too many enquiries', false);
        $this->assertSame(5, Enquiry::acrossAgencies()->count());
    }

    public function test_the_admin_can_switch_it_off_and_see_usage_and_other_sites_are_refused(): void
    {
        $this->home();
        $this->rpc('tools/list', [], 1, ['Origin' => 'https://evil.example'])->assertForbidden();
        $this->rpc('tools/list', [], 1, ['Origin' => 'https://chatgpt.com'])->assertOk();
        $this->connect();
        $this->tool('search_homes', ['suburb' => 'Seaview']);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/ai-assistants')->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/ai-assistants')->where('enabled', true)->where('tools.0.calls', 1)->where('clients.0.client', 'ChatGPT'));
        $this->actingAs($admin)->put('/admin/ai-assistants', ['enabled' => false])->assertRedirect();
        $this->assertFalse((bool) app(Settings::class)->get('mcp.enabled'));
        $this->rpc('tools/list')->assertStatus(503)->assertSee('switched off', false);

        $this->actingAs(User::factory()->create())->get('/admin/ai-assistants')->assertForbidden();
    }
}
