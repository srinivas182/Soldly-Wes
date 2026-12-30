<?php

namespace Tests\Feature\Demo;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\ListingWriter;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Demo\Demo;
use App\Domain\Demo\DemoAiClient;
use App\Domain\Demo\Models\DemoMessage;
use App\Domain\Feeds\Transports\FeedTransports;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Models\Listing;
use App\Domain\Messaging\TwilioClient;
use App\Domain\Offer\Models\Offer;
use App\Domain\Sale\Models\Sale;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Models\StorefrontPaymentAccount;
use App\Http\Controllers\Demo\DemoController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Database\Seeders\DemoPrivateHomesSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\DemoWorldSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** Sprint 14.6: demo mode for the prospect test site. */
class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        // Demo mode is read when the app boots, so it is switched on before that.
        foreach (['SOLDLY_DEMO' => 'true', 'AI_DRIVER' => 'none'] as $k => $v) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
    }

    protected function tearDown(): void
    {
        foreach (['SOLDLY_DEMO', 'AI_DRIVER'] as $k) {
            putenv($k);
            unset($_ENV[$k], $_SERVER[$k]);
        }
        parent::tearDown();
    }

    private function world(): void
    {
        Http::fake(['images.unsplash.com/*' => Http::response('not an image', 404)]); // drawn placeholders instead
        $this->seed(DemoSeeder::class);
        $this->seed(DemoWorldSeeder::class);
    }

    public function test_emails_texts_and_other_services_are_captured_not_sent(): void
    {
        $this->assertTrue(Demo::enabled());
        $user = User::factory()->create(['email' => 'pat@example.com']);
        $user->notify(new ResetPassword('token-1'));

        $email = DemoMessage::query()->where('kind', 'email')->firstOrFail();
        $this->assertSame('pat@example.com', $email->to);
        $this->assertSame('Reset your '.config('app.name').' password', $email->subject); // SoldSolo's own wording (Sprint 26.2)
        $this->assertIsString($email->payload['html'] ?? null);

        $sent = app(TwilioClient::class)->send(['To' => '+61412555101', 'From' => '+61400000000', 'Body' => 'Your open home starts in 30 minutes.']);
        $this->assertStringStartsWith('SM', $sent['sid']);
        $sms = DemoMessage::query()->where('kind', 'sms')->firstOrFail();
        $this->assertSame('+61412555101', $sms->to);
        $this->assertSame('Your open home starts in 30 minutes.', $sms->body);

        app(TwilioClient::class)->send(['To' => 'whatsapp:+61412555102', 'From' => 'whatsapp:+61400000000', 'Body' => 'Hi from WhatsApp']);
        $this->assertSame('+61412555102', DemoMessage::query()->where('kind', 'whatsapp')->value('to'));

        $response = Http::withToken('secret-token')->post('https://api.realestate.com.au/listing/v1/upload', ['id' => 'abc', 'password' => 'p']);
        $this->assertTrue($response->successful());
        $portal = DemoMessage::query()->where('kind', 'portal')->firstOrFail();
        $this->assertSame('[hidden]', $portal->payload['password']);

        $this->assertSame('Demo: the file was kept in "Messages sent" instead of being uploaded.', app(FeedTransports::class)->for('sftp')->upload(['host' => 'feeds.example.com'], 'listings.xml', '<xml/>'));
        $this->assertSame(1, DemoMessage::query()->where('kind', 'feed')->count());
    }

    public function test_only_allowed_hosts_are_reached(): void
    {
        $this->assertTrue(Demo::mayReach('POST', 'bedrock-runtime.ap-southeast-2.amazonaws.com'));
        $this->assertTrue(Demo::mayReach('GET', 'images.unsplash.com'));
        $this->assertFalse(Demo::mayReach('POST', 'images.unsplash.com'));
        $this->assertFalse(Demo::mayReach('POST', 'api.sydney.au1.twilio.com'));
        $this->assertFalse(Demo::mayReach('POST', 'api.stripe.com'));
        config(['services.stripe.secret' => 'sk_test_123']);
        $this->assertTrue(Demo::mayReach('POST', 'api.stripe.com')); // Stripe's own test mode is safe
        config(['soldly.demo.allow_hosts' => ['meili.internal']]);
        $this->assertTrue(Demo::mayReach('POST', 'meili.internal'));

        config(['soldly.demo.allowed_in_production' => false]);
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        Demo::assertAllowed();
    }

    public function test_one_click_sign_in_for_each_role_and_the_banner_and_noindex(): void
    {
        $this->world();
        $this->get('/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn ($page) => $page->where('demo.roles.agent.name', 'Sam Reid')->where('demo.ai_samples', true));
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /', false);

        foreach (['seller' => '/seller', 'buyer' => '/buyer', 'agent' => '/agent', 'principal' => '/agency'] as $role => $home) {
            $this->post('/demo/sign-in', ['role' => $role])->assertRedirect($home);
            $this->get($home)->assertOk();
            $this->post('/logout');
        }
        $this->post('/demo/sign-in', ['role' => 'admin'])->assertSessionHasErrors('role');
    }

    /** QA round 4: Try another role never opens an empty box, and Messages sent gives each email's links. */
    public function test_role_switching_is_a_full_page_load_and_email_links_can_be_opened_or_copied(): void
    {
        $this->world();
        $this->post('/demo/sign-in', ['role' => 'agent'], ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', '/agent');
        User::query()->where('email', 'mia@buyer.soldly.test')->delete();
        $this->from('/demo/messages')->post('/demo/sign-in', ['role' => 'buyer'])->assertRedirect('/demo/messages')
            ->assertSessionHas('error', 'The demo is being rebuilt. Try again in a minute.');

        $message = DemoMessage::query()->create(['kind' => 'email', 'to' => 'new@agency.test', 'subject' => 'Confirm your email', 'body' => 'Confirm', 'payload' => ['html' => '<html><head></head><body>'
            .'<a href="https://soldsolo.test/">SoldSolo</a><a href="https://soldsolo.test/verify-email/5/abc?expires=1&signature=x">Confirm my email</a>'
            .'<a href="https://soldsolo.test/unsubscribe">Unsubscribe</a><a href="mailto:help@soldsolo.test">Email us</a></body></html>']]);
        $this->get('/demo/messages')->assertInertia(fn ($page) => $page->where('messages.0.links', [
            ['label' => 'Confirm my email', 'url' => 'https://soldsolo.test/verify-email/5/abc?expires=1&signature=x'],
        ]));
        $email = $this->get("/demo/messages/{$message->id}/email")->assertOk();
        $this->assertStringContainsString('<head><base target="_top">', (string) $email->getContent());
        $this->assertStringContainsString('allow-top-navigation-by-user-activation', (string) $email->headers->get('Content-Security-Policy'));
    }

    public function test_the_six_demo_private_homes_can_be_added_to_an_older_demo_site_without_a_reset(): void
    {
        Http::fake(['images.unsplash.com/*' => Http::response('not an image', 404)]);
        $this->seed(DemoSeeder::class);
        $real = User::factory()->create(['email' => 'wes@example.com']);
        $before = Listing::acrossAgencies()->count();

        $this->seed(DemoPrivateHomesSeeder::class);
        $this->seed(DemoPrivateHomesSeeder::class); // twice changes nothing
        $this->assertSame($before + 6, Listing::acrossAgencies()->count());
        $this->assertSame(6, Listing::acrossAgencies()->whereNull('agency_id')->where('reaxml_unique_id', 'like', 'demo-private-%')->whereHas('photos')->count());
        $this->assertTrue($real->fresh() !== null);
        $this->assertTrue(Hash::check('password', (string) User::query()->where('email', 'lucy@seller.soldly.test')->value('password')));
    }

    public function test_the_demo_world_stays_in_the_demo_suburbs_when_other_states_have_the_same_names(): void
    {
        // A site with the full Australian suburb list (retest set 3, Sprint 70.11): Seaview VIC and Parkside SA come first.
        Suburb::query()->create(['name' => 'Seaview', 'postcode' => '3821', 'state' => 'VIC', 'latitude' => '-38.4', 'longitude' => '146.0']);
        Suburb::query()->create(['name' => 'Parkside', 'postcode' => '5063', 'state' => 'SA', 'latitude' => '-34.9', 'longitude' => '138.6']);
        $this->world();

        $this->assertSame(0, Listing::acrossAgencies()->where('reaxml_unique_id', 'like', 'demo-%')->where('state', '!=', 'QLD')->count());
        $fig = Listing::acrossAgencies()->where('reaxml_unique_id', 'demo-fig-tree-lane')->firstOrFail();
        $this->assertSame(['QLD', '4561'], [$fig->state, $fig->postcode]);

        // A site seeded before the fix: the one-off seeder moves the demo homes back, and leaves real homes alone.
        $vic = Suburb::query()->where('postcode', '3821')->firstOrFail();
        $fig->forceFill(['suburb_id' => $vic->id, 'state' => 'VIC', 'postcode' => '3821'])->save();
        $real = Listing::factory()->create(['suburb_id' => $vic->id, 'suburb_name' => 'Seaview', 'state' => 'VIC', 'postcode' => '3821', 'reaxml_unique_id' => 'R-1']);
        $this->seed(DemoPrivateHomesSeeder::class);
        $this->assertSame(['QLD', '4561'], [$fig->fresh()?->state, $fig->fresh()?->postcode]);
        $this->assertSame('VIC', $real->fresh()?->state);
    }

    public function test_the_demo_world_fills_every_role(): void
    {
        $this->world();

        $this->assertSame(17, Listing::acrossAgencies()->count()); // 11 plus six private sellers' homes (Sprint 70.8)
        $this->assertGreaterThanOrEqual(40, Listing::acrossAgencies()->withCount('media')->get()->sum('media_count'));
        $this->assertGreaterThanOrEqual(20, InspectionAttendance::query()->count());
        $this->assertSame(['open', 'settled', 'unconditional'], Sale::query()->orderBy('status')->pluck('status')->all());
        $this->assertSame(3, Offer::query()->whereHas('listing', fn ($q) => $q->where('reaxml_unique_id', 'demo-fig-tree-lane'))->where('status', 'submitted')->count());
        $this->assertSame(6, PipelineDeal::query()->count());
        $this->assertGreaterThanOrEqual(6, Conversation::query()->whereHas('messages')->count());
        $this->assertSame('active', CrmConnection::query()->value('status'));
        $this->assertStringContainsString('demo sandbox', app(CrmConnectors::class)->for('vaultre')->label());
        $this->assertGreaterThan(0, DemoMessage::query()->where('kind', 'email')->count());

        $this->post('/demo/sign-in', ['role' => 'agent']);
        $this->get('/agent')->assertOk()->assertInertia(fn ($page) => $page->where('myDay.tasks.today', fn ($tasks) => count($tasks) >= 2));
        $this->get('/demo/messages')->assertOk()->assertInertia(fn ($page) => $page->component('demo/messages')->where('pagination.total', fn ($n) => $n > 10));
    }

    public function test_every_ai_feature_answers_with_samples(): void
    {
        $this->world();
        $this->assertInstanceOf(DemoAiClient::class, app(AiClient::class));
        $fig = Listing::acrossAgencies()->where('reaxml_unique_id', 'demo-fig-tree-lane')->firstOrFail();
        $sam = User::query()->where('email', 'sam@northbank.soldly.test')->firstOrFail();

        $draft = app(ListingWriter::class)->write($fig, $sam, 'warm');
        $this->assertCount(3, $draft['headlines']);
        $this->assertStringContainsString('Seaview', $draft['description']);

        $this->post('/demo/sign-in', ['role' => 'agent']);
        $conversation = Conversation::query()->where('listing_id', $fig->id)->whereHas('messages', fn ($q) => $q->where('direction', 'in'))->firstOrFail();
        $answer = (string) $this->postJson("/agent/copilot/draft/{$conversation->id}")->assertOk()->json('request.answer');
        $this->assertStringContainsString('Sam Reid', $answer);

        $deal = PipelineDeal::query()->where('agent_id', $sam->id)->firstOrFail();
        $this->postJson('/agent/copilot/notes', ['text' => 'Met the owners. Send the appraisal tomorrow, call the bank on Friday', 'deal_id' => $deal->id])->assertOk()
            ->assertJsonPath('request.json.tasks.0.title', 'Send the appraisal');

        $this->postJson('/agent/copilot/ask', ['question' => 'Who inspected 9 Fig Tree Lane but hasn’t made an offer?'])->assertOk()->assertJsonPath('query.type', 'inspected_no_offer');
        $this->assertSame(DemoAiClient::MODEL, (string) CopilotRequest::query()->where('feature', 'notes')->latest('id')->value('model'));
    }

    public function test_the_payment_page_is_a_stand_in_and_tells_soldly_it_was_paid(): void
    {
        $session = app(StripeClient::class)->post('/v1/checkout/sessions', [
            'mode' => 'payment', 'client_reference_id' => 'order-1', 'success_url' => url('/seller?paid=1'), 'cancel_url' => url('/seller'),
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'aud', 'unit_amount' => 49900, 'product_data' => ['name' => 'SoldSolo Plus']]]],
        ]);
        $this->assertStringStartsWith(url('/demo/checkout/'), (string) $session['url']);

        $this->get('/demo/checkout/'.$session['id'])->assertOk()->assertInertia(fn ($page) => $page->component('demo/checkout')->where('items.0.amount', '$499.00'));
        $this->post('/demo/checkout/'.$session['id'])->assertRedirect(url('/seller?paid=1'));
        $event = StripeEvent::query()->firstOrFail();
        $this->assertSame('checkout.session.completed', $event->type);
        $this->assertSame('order-1', $event->object()['client_reference_id']);
    }

    /** A new agency on the demo connects Stripe and comes back ready to take payments (Wes demo guide, 20 Dec 2026). */
    public function test_stripe_onboarding_finishes_on_the_demo(): void
    {
        $agency = Agency::factory()->create();
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Coastal', 'slug' => 'coastal']);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();

        $this->actingAs($principal)->post('/agency/payments/connect')->assertRedirect(url('/agency/payments/return'));
        $account = StorefrontPaymentAccount::query()->where('storefront_id', $storefront->id)->sole();
        $this->assertSame('pending', $account->status);
        $this->assertTrue(DemoMessage::query()->where('subject', 'Stripe: POST /v1/account_links')->exists());

        $this->actingAs($principal)->get('/agency/payments/return')->assertRedirect();
        $account->refresh();
        $this->assertSame('active', $account->status);
        $this->assertTrue($account->charges_enabled);
    }

    /** realestate.com.au and Domain answer like the real APIs on the demo (Wes demo guide, 20 Dec 2026). */
    public function test_the_portals_answer_on_the_demo_so_listings_go_live(): void
    {
        $this->assertSame('demo', config('syndication.rea.client_id'));
        $token = Http::asForm()->post((string) config('syndication.rea.token_url'), ['grant_type' => 'client_credentials'])->json('access_token');
        $this->assertStringStartsWith('demo-', (string) $token);

        $upload = Http::withBody('<propertyList><residential><uniqueID>01abc</uniqueID></residential></propertyList>', 'application/xml')->post((string) config('syndication.rea.upload_url'))->json('uploadId');
        $report = Http::get(rtrim((string) config('syndication.rea.report_url'), '/').'/'.$upload)->json();
        $this->assertSame('COMPLETE', $report['progress']);
        $this->assertSame(['01abc', 'ACCEPTED'], [$report['listings'][0]['uniqueId'], $report['listings'][0]['status']]);
        $this->assertStringStartsWith('https://www.realestate.com.au/property-demo-', $report['listings'][0]['url']);

        $sent = Http::post(rtrim((string) config('syndication.domain.api_url'), '/').'/v1/listings/residential', ['x' => 1])->json();
        $this->assertSame('Processed', Http::get(rtrim((string) config('syndication.domain.api_url'), '/').'/v1/listings/processingReports/'.$sent['id'])->json('status'));
        $this->assertTrue(DemoMessage::query()->where('kind', 'portal')->exists());
    }

    public function test_the_banner_only_says_ai_answers_are_samples_when_ai_is_off(): void
    {
        config(['ai.driver' => 'anthropic']);
        $this->assertFalse(DemoController::shared()['ai_samples'] ?? true);
        config(['ai.driver' => 'none']);
        $this->assertTrue(DemoController::shared()['ai_samples'] ?? false);
    }
}
