<?php

namespace Tests\Feature\Inbox;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\Channels\ChannelRegistry;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Messaging\Segments;
use App\Domain\Messaging\SmsRules;
use App\Domain\Messaging\TwilioClient;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

class MessagingTest extends BillingTestCase
{
    private User $seller;

    private Listing $listing;

    private int $sid = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'messaging.twilio.account_sid' => 'AC123', 'messaging.twilio.auth_token' => 'tok', 'messaging.twilio.sms_from' => '+61400000000',
            'messaging.twilio.whatsapp_from' => '+61400000001', 'messaging.twilio.whatsapp_reopen_template' => 'HX123', 'inbox.inbound_domain' => 'in.soldly.test',
        ]);
        Notification::fake();
        Http::fake(function (HttpRequest $request) {
            if (str_starts_with($request->url(), 'https://api.sydney.au1.twilio.com/2010-04-01/Accounts/AC123/Messages.json')) {
                return Http::response(['sid' => 'SM'.(++$this->sid), 'status' => 'queued'], 201);
            }

            return Http::response(['id' => 'ii_1']);
        });
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now(),
            'street_number' => '12', 'street_name' => 'Harbour St']);
    }

    private function conversation(string $mobile = '0412 345 678'): Conversation
    {
        app(ListingEnquiries::class)->receive($this->listing, ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => $mobile, 'message' => 'Hi']);

        return Conversation::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, string>  $params
     */
    private function twilio(string $path, array $params, bool $sign = true): TestResponse
    {
        $url = 'http://'.config('soldly.domains.platform', 'soldly.test').$path;

        return $this->withHeader('X-Twilio-Signature', $sign ? TwilioClient::sign($url, $params, 'tok') : 'bad')->post($url, $params);
    }

    public function test_sellers_text_buyers_from_soldlys_number_and_usage_is_counted(): void
    {
        $c = $this->conversation();
        $this->actingAs($this->seller)->post("/seller/inbox/{$c->id}/reply", ['body' => 'Yes, it is available.', 'channel' => 'sms'])->assertSessionHasNoErrors();

        Http::assertSent(fn (HttpRequest $r) => $r['To'] === '+61412345678' && $r['From'] === '+61400000000'
            && $r['Body'] === "Yes, it is available.\n– Seller of 12 Harbour St (SoldSolo)" && str_ends_with($r['StatusCallback'], '/webhooks/twilio/status'));
        $message = Message::query()->where('direction', 'out')->sole();
        $this->assertSame(['sent', 'SM1'], [$message->status, $message->provider_id]);
        $this->assertSame(1, (int) DB::table('message_usage')->where('owner_user_id', $this->seller->id)->value('segments'));

        $this->twilio('/webhooks/twilio/status', ['MessageSid' => 'SM1', 'MessageStatus' => 'delivered'])->assertNoContent();
        $this->assertSame('delivered', $message->fresh()?->status);
        $this->twilio('/webhooks/twilio/status', ['MessageSid' => 'SM1', 'MessageStatus' => 'failed'], false)->assertForbidden();
    }

    public function test_texts_back_join_the_conversation_and_stop_is_honoured(): void
    {
        $c = $this->conversation();
        $this->actingAs($this->seller)->post("/seller/inbox/{$c->id}/reply", ['body' => 'Saturday at 11?', 'channel' => 'sms']);

        $this->twilio('/webhooks/twilio/messages', ['From' => '+61412345678', 'To' => '+61400000000', 'Body' => 'Perfect, see you then', 'MessageSid' => 'SMin1'])
            ->assertOk()->assertHeader('Content-Type', 'text/xml; charset=utf-8');
        $this->assertSame(['in', 'sms', 'Perfect, see you then'], [Message::query()->latest('id')->firstOrFail()->direction, Message::query()->latest('id')->firstOrFail()->channel, Message::query()->latest('id')->firstOrFail()->body]);
        $this->assertSame('open', $c->fresh()?->status);

        $this->twilio('/webhooks/twilio/messages', ['From' => '+61412345678', 'To' => '+61400000000', 'Body' => 'STOP', 'MessageSid' => 'SMin2']);
        $this->assertNotNull(Contact::query()->sole()->sms_opted_out_at);
        $this->actingAs($this->seller)->post("/seller/inbox/{$c->id}/reply", ['body' => 'One more thing', 'channel' => 'sms'])->assertSessionHasErrors('body');
        $this->actingAs($this->seller)->get("/seller/inbox/{$c->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('current.contact.can_text', false)->where('current.contact.texts_stopped', true));

        $this->twilio('/webhooks/twilio/messages', ['From' => '+61412345678', 'To' => '+61400000000', 'Body' => 'Start', 'MessageSid' => 'SMin3']);
        $this->assertNull(Contact::query()->sole()->sms_opted_out_at);
        $this->twilio('/webhooks/twilio/messages', ['From' => '+61412345678', 'Body' => 'x'], false)->assertForbidden();
    }

    public function test_whatsapp_replies_after_24_hours_wait_for_the_buyer_to_reopen_the_chat(): void
    {
        $c = $this->conversation();
        $this->actingAs($this->seller)->post("/seller/inbox/{$c->id}/reply", ['body' => 'Here are the strata details.', 'channel' => 'whatsapp']);

        Http::assertSent(fn (HttpRequest $r) => ($r['ContentSid'] ?? null) === 'HX123' && $r['To'] === 'whatsapp:+61412345678');
        $held = Message::query()->where('direction', 'out')->sole();
        $this->assertSame('held', $held->status);

        $this->twilio('/webhooks/twilio/messages', ['From' => 'whatsapp:+61412345678', 'To' => 'whatsapp:+61400000001', 'Body' => 'Hi, what is it?', 'MessageSid' => 'WAin1']);
        $this->assertSame('sent', $held->fresh()?->status);
        Http::assertSent(fn (HttpRequest $r) => ($r['Body'] ?? null) === "Here are the strata details.\n– Seller of 12 Harbour St (SoldSolo)" && $r['From'] === 'whatsapp:+61400000001');

        // Within the window, replies go straight away.
        $this->actingAs($this->seller)->post("/seller/inbox/{$c->id}/reply", ['body' => 'Anything else?', 'channel' => 'whatsapp']);
        $this->assertSame('sent', Message::query()->latest('id')->firstOrFail()->status);
    }

    public function test_private_sales_have_a_fair_use_cap(): void
    {
        app(Settings::class)->set('messaging.seller_cap', 1);
        $c = $this->conversation();
        $this->actingAs($this->seller)->post("/seller/inbox/{$c->id}/reply", ['body' => 'First', 'channel' => 'sms'])->assertSessionHasNoErrors();
        $this->actingAs($this->seller)->post("/seller/inbox/{$c->id}/reply", ['body' => 'Second', 'channel' => 'sms'])->assertSessionHasErrors('body');
    }

    public function test_agencies_messages_beyond_the_allowance_are_billed_on_the_next_invoice(): void
    {
        $this->seed(AgencyPlanSeeder::class);
        $agency = Agency::factory()->create(['stripe_customer_id' => 'cus_1']);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        app(AgencyBilling::class)->startTrial($agency, AgencyPlan::query()->where('slug', 'starter')->firstOrFail(), BillingInterval::Month);
        app(Settings::class)->set('messaging.allowance', ['starter' => 2, 'pro' => 2000, 'network' => 5000]);
        DB::table('message_usage')->insert([
            ['agency_id' => $agency->id, 'owner_user_id' => null, 'listing_id' => null, 'period' => '2026-11', 'channel' => 'sms', 'messages' => 4, 'segments' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['agency_id' => $agency->id, 'owner_user_id' => null, 'listing_id' => null, 'period' => '2026-11', 'channel' => 'whatsapp', 'messages' => 2, 'segments' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->artisan('soldly:messaging:bill', ['period' => '2026-11'])->assertSuccessful();
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.stripe.com/v1/invoiceitems' && $r['customer'] === 'cus_1' && (int) $r['amount'] === 5 * 8 + 0 * 10 && $r['currency'] === 'aud');
        $this->artisan('soldly:messaging:bill', ['period' => '2026-11']);
        Http::assertSentCount(1);

        Carbon::setTestNow(Carbon::parse('2026-11-20'));
        $this->actingAs($principal)->get('/agency/billing')->assertInertia(fn (AssertableInertia $p) => $p->where('messages.used', 7)->where('messages.over', 5)->where('messages.allowance', 2));
        Carbon::setTestNow();
    }

    public function test_message_rules(): void
    {
        $this->assertSame(1, Segments::count(str_repeat('a', 160)));
        $this->assertSame(2, Segments::count(str_repeat('a', 161)));
        $this->assertSame(2, Segments::count(str_repeat('é', 80).'😀'));
        $this->assertTrue(SmsRules::inQuietHours(Carbon::parse('2026-12-09 21:00', 'Australia/Sydney')));
        $this->assertFalse(SmsRules::inQuietHours(Carbon::parse('2026-12-09 09:00', 'Australia/Sydney')));
        $this->assertSame('2026-12-10 08:00', SmsRules::nextSendTime(Carbon::parse('2026-12-09 22:00', 'Australia/Sydney'))->setTimezone('Australia/Sydney')->format('Y-m-d H:i'));
        $this->assertTrue(SmsRules::isStop(' Stop. '));
        $this->assertTrue(app(ChannelRegistry::class)->has('sms'));
        config(['messaging.twilio.account_sid' => null]);
        $this->assertFalse(app(ChannelRegistry::class)->has('sms'));
    }
}
