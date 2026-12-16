<?php

namespace Tests\Feature\Mobile;

use App\Domain\Billing\Notifications\InvoiceIssued;
use App\Domain\Listing\Notifications\ListingEnquiryReceived;
use App\Domain\Mobile\FcmClient;
use App\Domain\Mobile\Jobs\SendPhonePush;
use App\Domain\Mobile\Models\DeviceToken;
use App\Domain\Mobile\PhonePush;
use App\Domain\Offer\Notifications\OfferReceived;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Sprint 15B.2: phone notifications through Firebase Cloud Messaging. */
class PhonePushTest extends TestCase
{
    use RefreshDatabase;

    private const APP_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 SoldlyApp/1';

    private function fcmOn(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        config(['services.fcm.service_account' => base64_encode(json_encode(['project_id' => 'soldly-test', 'client_email' => 'push@soldly-test.iam.gserviceaccount.com', 'private_key' => $pem]))]);
    }

    private function phone(User $user, string $token = 'tok-aaaaaaaaaaaaaaaaaaaaaaaaaaaa'): DeviceToken
    {
        return DeviceToken::query()->create(['user_id' => $user->id, 'platform' => 'ios', 'token' => $token, 'last_seen_at' => now()]);
    }

    public function test_bell_items_of_wanted_kinds_go_to_phones_and_quiet_hours_hold_all_but_offers(): void
    {
        Queue::fake();
        $this->fcmOn();
        $agent = User::factory()->create();
        $this->phone($agent);
        $push = app(PhonePush::class);
        $message = ['title' => 'New enquiry about 7 Elm Court', 'body' => 'Priya asked about the price.', 'url' => '/agent/inbox'];

        $this->travelTo(CarbonImmutable::parse('2026-12-16 14:00', 'Australia/Sydney'));
        $push->bellItem($agent, ListingEnquiryReceived::class, $message);
        Queue::assertPushed(SendPhonePush::class, fn (SendPhonePush $job) => $job->userId === $agent->id && $job->delay === null);

        $this->travelTo(CarbonImmutable::parse('2026-12-16 22:30', 'Australia/Sydney'));
        $push->bellItem($agent, ListingEnquiryReceived::class, $message);
        Queue::assertPushed(SendPhonePush::class, fn (SendPhonePush $job) => $job->delay instanceof \DateTimeInterface
            && CarbonImmutable::instance($job->delay)->setTimezone('Australia/Sydney')->format('Y-m-d H:i') === '2026-12-17 07:00');
        $push->bellItem($agent, OfferReceived::class, $message); // offers don't wait
        Queue::assertPushed(SendPhonePush::class, 3);
        Queue::assertPushed(SendPhonePush::class, fn (SendPhonePush $job) => $job->delay === null && $job->userId === $agent->id);

        // Not a phone kind, kind switched off, or no phone: nothing.
        $push->bellItem($agent, InvoiceIssued::class, $message);
        $agent->forceFill(['push_preferences' => ['enquiries' => false]])->save();
        $push->bellItem($agent->fresh(), ListingEnquiryReceived::class, $message);
        $push->bellItem(User::factory()->create(), OfferReceived::class, $message);
        Queue::assertPushed(SendPhonePush::class, 3);
    }

    public function test_nothing_is_queued_until_push_is_set_up(): void
    {
        Queue::fake();
        $agent = User::factory()->create();
        $this->phone($agent);
        app(PhonePush::class)->bellItem($agent, OfferReceived::class, ['title' => 'x', 'body' => 'y', 'url' => null]);
        Queue::assertNothingPushed();
    }

    public function test_sending_signs_in_to_google_and_forgets_phones_that_are_gone(): void
    {
        $this->fcmOn();
        $agent = User::factory()->create();
        $live = $this->phone($agent, 'live-token-aaaaaaaaaaaaaaaaaaaa');
        $gone = $this->phone($agent, 'gone-token-aaaaaaaaaaaaaaaaaaaa');
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => fn (HttpRequest $r) => str_contains($r->body(), 'gone-token')
                ? Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                : Http::response(['name' => 'projects/soldly-test/messages/1']),
        ]);

        (new SendPhonePush($agent->id, ['title' => 'New offer on 7 Elm Court', 'body' => '$910,000 from Priya', 'url' => '/agent/offers']))->handle(app(FcmClient::class));

        Http::assertSent(fn (HttpRequest $r) => $r->url() === FcmClient::TOKEN_URL && str_starts_with((string) $r['assertion'], 'eyJ'));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://fcm.googleapis.com/v1/projects/soldly-test/messages:send'
            && $r->hasHeader('Authorization', 'Bearer ya29.test') && $r['message']['token'] === 'live-token-aaaaaaaaaaaaaaaaaaaa'
            && $r['message']['notification']['title'] === 'New offer on 7 Elm Court' && $r['message']['data']['url'] === '/agent/offers');
        $this->assertNotNull($live->fresh()?->last_sent_at);
        $this->assertModelMissing($gone);
    }

    public function test_the_app_registers_a_phone_and_signing_out_stops_it(): void
    {
        $agent = User::factory()->create();
        $other = User::factory()->create();
        $this->phone($other, 'shared-phone-aaaaaaaaaaaaaaaaaaa');

        $this->actingAs($agent)->postJson('/app/devices', ['token' => 'shared-phone-aaaaaaaaaaaaaaaaaaa', 'platform' => 'ios'])->assertNotFound(); // the website can't
        $this->withHeader('User-Agent', self::APP_UA)->postJson('/app/devices', ['token' => 'shared-phone-aaaaaaaaaaaaaaaaaaa', 'platform' => 'ios', 'label' => 'iPhone'])->assertOk();
        $this->assertSame([$agent->id], DeviceToken::query()->pluck('user_id')->all()); // the phone moved to whoever signed in on it

        $this->post('/logout');
        $this->assertSame(0, DeviceToken::query()->count());
    }

    public function test_people_choose_kinds_and_stop_a_phone(): void
    {
        $agent = User::factory()->create();
        $phone = $this->phone($agent);
        $someoneElses = $this->phone(User::factory()->create(), 'other-token-aaaaaaaaaaaaaaaaaaa');

        $this->actingAs($agent)->get('/settings/notifications')->assertOk()
            ->assertInertia(fn ($page) => $page->component('settings/notifications')->where('preferences.offers', true)->has('devices', 1)->where('push_ready', false));
        $this->put('/settings/notifications', ['preferences' => ['enquiries' => true, 'inspections' => false, 'offers' => true, 'messages' => false]])->assertRedirect();
        $this->assertSame(['enquiries' => true, 'inspections' => false, 'offers' => true, 'messages' => false], PhonePush::preferences($agent->fresh()));

        $this->delete("/settings/notifications/devices/{$someoneElses->id}")->assertNotFound();
        $this->delete("/settings/notifications/devices/{$phone->id}")->assertRedirect();
        $this->assertModelMissing($phone);
        $this->assertModelExists($someoneElses);
    }
}
