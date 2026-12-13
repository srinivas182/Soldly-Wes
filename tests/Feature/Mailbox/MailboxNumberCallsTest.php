<?php

namespace Tests\Feature\Mailbox;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Campaigns\Mail\CampaignEmail;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactConsent;
use App\Domain\Contact\Workspace\ContactTimeline;
use App\Domain\Contact\Workspace\ContactWorkspace;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Mail\ConversationMessageMail;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Mailbox\Mailboxes;
use App\Domain\Mailbox\MailConnection;
use App\Domain\Mailbox\OutlookMailbox;
use App\Domain\Messaging\TwilioClient;
use App\Domain\Newsletter\Newsletter;
use App\Domain\Newsletter\Newsletters;
use App\Domain\Plans\FollowUpPlans;
use App\Domain\Plans\PlanEnrolment;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

/** Sprint 33.6: the agent's own mailbox, own text number, delivery reports and call outcomes. */
class MailboxNumberCallsTest extends TestCase
{
    use RefreshDatabase;

    private const GMAIL = 'https://gmail.googleapis.com/gmail/v1/users/me';

    private const TWILIO = 'https://api.sydney.au1.twilio.com/2010-04-01/Accounts/AC123';

    private Agency $agency;

    private User $principal;

    private User $sam;

    /** @var array<string, array<string, mixed>> Gmail messages the fake API holds */
    private array $gmail = [];

    /** @var list<array<string, mixed>> */
    private array $gmailSent = [];

    /** @var array<string, mixed>|null what the fake Microsoft Graph returns */
    private ?array $graph = null;

    private ?string $pem = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'mail.from.address' => 'hello@soldly.test', 'inbox.inbound_domain' => 'in.soldly.test',
            'calendar.google.client_id' => 'gid', 'calendar.google.client_secret' => 'gsecret',
            'messaging.twilio.account_sid' => 'AC123', 'messaging.twilio.auth_token' => 'tok', 'messaging.twilio.sms_from' => '+61400000000', 'messaging.voice.bundle_sid' => 'BU1']);
        Notification::fake();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        Carbon::setTestNow(Carbon::parse('2027-04-12 10:00', 'Australia/Sydney'));
        Http::fake(fn (HttpRequest $r) => $this->fakeApi($r));
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong', 'licence_state' => 'VIC']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Real Estate Geelong', 'slug' => 'geelong']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Jess Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent', 'email' => 'sam@geelong.test']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function fakeApi(HttpRequest $r): PromiseInterface
    {
        $url = $r->url();
        if ($url === 'https://oauth2.googleapis.com/token') {
            return Http::response(['access_token' => 'ya29', 'refresh_token' => 'r1', 'expires_in' => 3600]);
        }
        if (str_starts_with($url, 'https://graph.microsoft.com/v1.0/me/messages') && $this->graph !== null) {
            return Http::response($this->graph);
        }
        if (str_starts_with($url, 'https://sns.ap-southeast-2.amazonaws.com/') && $this->pem !== null) {
            return Http::response($this->pem);
        }
        if (str_starts_with($url, 'https://openidconnect.googleapis.com/v1/userinfo')) {
            return Http::response(['email' => 'Sam.Agent@gmail.test']);
        }
        if (str_starts_with($url, self::GMAIL.'/messages/send')) {
            $this->gmailSent[] = $r->data();

            return Http::response(['id' => 'sent1', 'threadId' => 't-sent']);
        }
        if (str_starts_with($url, self::GMAIL.'/messages?')) {
            return Http::response(['messages' => array_map(fn ($id) => ['id' => $id], array_keys($this->gmail))]);
        }
        if (str_starts_with($url, self::GMAIL.'/messages/')) {
            $id = (string) explode('?', substr($url, strlen(self::GMAIL.'/messages/')))[0];

            return Http::response($this->gmail[$id] ?? [], isset($this->gmail[$id]) ? 200 : 404);
        }
        if (str_starts_with($url, self::TWILIO.'/AvailablePhoneNumbers/AU/Mobile.json')) {
            return Http::response(['available_phone_numbers' => [['phone_number' => '+61491570006']]]);
        }
        if (str_starts_with($url, self::TWILIO.'/IncomingPhoneNumbers')) {
            return Http::response($r->method() === 'DELETE' ? [] : ['sid' => 'PN1', 'phone_number' => '+61491570006'], $r->method() === 'DELETE' ? 204 : 201);
        }
        if (str_starts_with($url, self::TWILIO.'/Messages.json')) {
            return Http::response(['sid' => 'SM'.count(Http::recorded()), 'status' => 'queued'], 201);
        }

        return Http::response(['id' => 'ii_1']);
    }

    /** @param  array<string, string>  $headers */
    private function gmailMessage(string $id, string $thread, array $headers, string $snippet, string $at, string $body = ''): void
    {
        $this->gmail[$id] = ['id' => $id, 'threadId' => $thread, 'snippet' => $snippet, 'internalDate' => (string) (Carbon::parse($at)->getTimestamp() * 1000),
            'payload' => ['headers' => array_map(fn ($k, $v) => ['name' => $k, 'value' => $v], array_keys($headers), $headers),
                'mimeType' => 'text/plain', 'body' => ['data' => rtrim(strtr(base64_encode($body !== '' ? $body : $snippet), '+/', '-_'), '=')]]];
    }

    private function contact(string $name, string $email, ?string $mobile = null): Contact
    {
        return Contact::query()->create(['agency_id' => $this->agency->id, 'name' => $name, 'email' => $email, 'mobile' => $mobile, 'kind' => 'buyer', 'source' => 'manual', 'agent_id' => $this->sam->id]);
    }

    private function connectGmail(): MailConnection
    {
        $this->actingAs($this->sam)->withSession(['mailbox_state' => ['state' => str_repeat('s', 40), 'provider' => 'google', 'agency' => $this->agency->id, 'back' => '/agent']])
            ->get('/mailbox/google/callback?state='.str_repeat('s', 40).'&code=abc')->assertRedirect('/agent')->assertSessionHas('status');

        return MailConnection::query()->sole();
    }

    public function test_only_emails_with_known_contacts_are_logged_and_private_threads_stay_with_the_agent(): void
    {
        $bea = $this->contact('Bea Buyer', 'bea@buyer.test');
        $this->gmailMessage('m1', 't1', ['From' => 'Bea Buyer <BEA@buyer.test>', 'To' => 'sam.agent@gmail.test', 'Subject' => 'Saturday?'], 'Can we look on Saturday?', '2027-04-11 09:00');
        $this->gmailMessage('m2', 't2', ['From' => 'sam.agent@gmail.test', 'To' => 'Bea <bea@buyer.test>, mum@family.test', 'Subject' => 'Re: Saturday?'], 'Yes, 10am works.', '2027-04-11 10:00');
        $this->gmailMessage('m3', 't3', ['From' => 'mum@family.test', 'To' => 'sam.agent@gmail.test', 'Subject' => 'Dinner'], 'Dinner Sunday?', '2027-04-11 11:00');

        $connection = $this->connectGmail();
        $this->assertSame('sam.agent@gmail.test', $connection->account_email);
        $this->assertSame(2, DB::table('contact_emails')->count()); // the dinner email is never kept
        $this->assertSame(['in', 'out'], DB::table('contact_emails')->orderBy('sent_at')->pluck('direction')->all());
        $this->assertNotNull($connection->refresh()->synced_through);
        $this->assertSame(0, app(Mailboxes::class)->sync($connection)); // nothing twice

        $titles = fn (?int $viewer) => collect(app(ContactTimeline::class)->for($bea, 'agent', $viewer))->where('kind', 'email')->pluck('title')->all();
        $this->assertContains('Email from them to Sam Agent: Saturday?', $titles($this->principal->id));

        // Private: the whole thread disappears for everyone but Sam.
        $this->actingAs($this->sam)->get("/agent/contacts/{$bea->id}")->assertInertia(fn (AssertableInertia $page) => $page->has('emails', 2));
        $id = (int) DB::table('contact_emails')->where('provider_id', 'm1')->value('id');
        $this->actingAs($this->principal)->post("/contact-emails/{$id}/private", ['private' => true])->assertNotFound(); // only the mailbox owner
        $this->actingAs($this->sam)->post("/contact-emails/{$id}/private", ['private' => true])->assertSessionHas('status');
        $this->assertNotContains('Email from them to Sam Agent: Saturday?', $titles($this->principal->id));
        $this->assertContains('Email from them to Sam Agent (private): Saturday?', $titles($this->sam->id));

        // A new message in a private thread stays private.
        $this->gmailMessage('m4', 't1', ['From' => 'bea@buyer.test', 'To' => 'sam.agent@gmail.test', 'Subject' => 'Re: Saturday?'], 'Great, see you then', '2027-04-12 09:00');
        app(Mailboxes::class)->sync($connection);
        $this->assertTrue((bool) DB::table('contact_emails')->where('provider_id', 'm4')->value('private'));

        $this->actingAs($this->sam)->get('/agent')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('myDay.mailbox.connected.email', 'sam.agent@gmail.test')->where('myDay.mailbox.connected.send_from', true));
        $this->actingAs($this->sam)->delete('/mailbox')->assertSessionHas('status');
        $this->assertSame(0, MailConnection::query()->count());
        $this->assertSame(3, DB::table('contact_emails')->count()); // what was logged stays
    }

    public function test_inbox_replies_go_from_the_agents_own_address_and_answers_come_back(): void
    {
        $bea = $this->contact('Bea Buyer', 'bea@buyer.test');
        $connection = $this->connectGmail();
        $inbox = app(Inbox::class);
        $conversation = $inbox->conversationFor(['agency_id' => $this->agency->id, 'owner_user_id' => null], $bea, null, 'manual', false);
        $inbox->reply($conversation, $this->sam, 'Hi Bea, the contract is attached.', 'email');

        $this->assertCount(1, $this->gmailSent);
        $raw = (string) base64_decode(strtr((string) $this->gmailSent[0]['raw'], '-_', '+/'));
        $this->assertStringContainsString('From: sam.agent@gmail.test', $raw);
        $this->assertStringContainsString('<bea@buyer.test>', $raw);
        Mail::assertNothingSent();
        $message = Message::query()->where('direction', 'out')->sole();
        $this->assertSame(['t-sent', 'sam.agent@gmail.test'], [$message->meta['mail_thread'] ?? null, $message->meta['sent_from'] ?? null]);

        // Bea answers in her mail app: it comes back into the same conversation, without the quoted history.
        $this->gmailMessage('r1', 't-sent', ['From' => 'bea@buyer.test', 'To' => 'sam.agent@gmail.test', 'Subject' => 'Re: General enquiry'], 'Thanks!', '2027-04-12 11:00',
            "Thanks, signed and back to you.\n\nOn Mon, 12 Apr 2027 at 10:00 Sam Agent wrote:\n> Hi Bea, the contract is attached.");
        Carbon::setTestNow(now()->addHours(2));
        app(Mailboxes::class)->sync($connection);
        $in = Message::query()->where('conversation_id', $conversation->id)->where('direction', 'in')->sole();
        $this->assertSame('Thanks, signed and back to you.', $in->body);
        app(Mailboxes::class)->sync($connection->refresh());
        $this->assertSame(1, Message::query()->where('direction', 'in')->count()); // not twice

        // With "send from my address" off, replies go from Soldly's address as before.
        $connection->forceFill(['send_from' => false])->save();
        $inbox->reply($conversation->refresh(), $this->sam, 'Second reply', 'email');
        $this->assertCount(1, $this->gmailSent);
        Mail::assertSent(ConversationMessageMail::class, 1);
    }

    public function test_microsoft_365_messages_are_read_from_graph(): void
    {
        $this->graph = ['value' => [
            ['id' => 'AAM1', 'conversationId' => 'C1', 'subject' => 'Offer', 'bodyPreview' => 'We’d like to offer', 'isDraft' => false, 'receivedDateTime' => '2027-04-11T01:00:00Z',
                'from' => ['emailAddress' => ['address' => 'Bea@Buyer.test']], 'toRecipients' => [['emailAddress' => ['address' => 'sam@geelong.test']]], 'ccRecipients' => []],
            ['id' => 'AAM2', 'isDraft' => true, 'receivedDateTime' => '2027-04-11T02:00:00Z', 'from' => ['emailAddress' => ['address' => 'sam@geelong.test']]],
        ]];
        $c = new MailConnection(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'provider' => 'microsoft', 'account_email' => 'sam@geelong.test', 'tokens' => ['access' => 'x', 'expires_at' => now()->addHour()->getTimestamp()]]);
        $messages = app(OutlookMailbox::class)->since($c, now()->subDay());
        $this->assertCount(1, $messages);
        $this->assertSame(['AAM1', 'C1', 'bea@buyer.test', ['sam@geelong.test']], [$messages[0]['id'], $messages[0]['thread_id'], $messages[0]['from'], $messages[0]['to']]);
    }

    public function test_principals_give_agents_their_own_text_number_and_texts_to_it_land_with_the_agent(): void
    {
        $this->actingAs($this->sam)->post("/agency/agent-numbers/{$this->sam->id}")->assertForbidden();
        $this->actingAs($this->principal)->get('/agency/agent-numbers')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/agent-numbers')->where('available', true)->has('team', 2));
        $this->actingAs($this->principal)->post("/agency/agent-numbers/{$this->sam->id}")->assertSessionHas('status');
        $this->assertSame('+61491570006', DB::table('agent_numbers')->where('user_id', $this->sam->id)->value('number'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/IncomingPhoneNumbers.json') && $r['SmsUrl'] === url('/webhooks/twilio/messages') && $r['BundleSid'] === 'BU1');

        // A text from someone new to Sam's number: a new contact for Sam and a thread in his inbox.
        $url = 'http://'.config('soldly.domains.platform', 'soldly.test').'/webhooks/twilio/messages';
        $params = ['From' => '+61412000111', 'To' => '+61491570006', 'Body' => 'Hi Sam, is the Bay St house still for sale?', 'MessageSid' => 'SMin1'];
        $this->withHeader('X-Twilio-Signature', TwilioClient::sign($url, $params, 'tok'))->post($url, $params)->assertOk();
        $contact = Contact::query()->where('mobile', '+61412000111')->sole();
        $this->assertSame([$this->agency->id, $this->sam->id, 'sms'], [$contact->agency_id, $contact->agent_id, $contact->source]);
        $conversation = Conversation::query()->where('contact_id', $contact->id)->sole();
        $this->assertSame($this->sam->id, $conversation->assigned_to);
        $this->assertSame('Hi Sam, is the Bay St house still for sale?', Message::query()->where('direction', 'in')->sole()->body);

        // Sam's reply goes from his own number.
        app(Inbox::class)->reply($conversation, $this->sam, 'Yes it is!', 'sms');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/Messages.json') && $r['From'] === '+61491570006' && $r['To'] === '+61412000111');

        $this->actingAs($this->principal)->delete("/agency/agent-numbers/{$this->sam->id}")->assertSessionHas('status');
        $this->assertSame('released', DB::table('agent_numbers')->value('status'));
    }

    public function test_ses_bounces_and_complaints_mark_the_send_and_protect_the_person(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        $csr = openssl_csr_new(['commonName' => 'sns.amazonaws.com'], $key);
        $cert = openssl_csr_sign($csr, null, $key, 1);
        openssl_x509_export($cert, $pem);
        $certUrl = 'https://sns.ap-southeast-2.amazonaws.com/SimpleNotificationService-test.pem';
        $this->pem = $pem;
        $topic = 'arn:aws:sns:ap-southeast-2:123456789012:soldly-ses-events';
        config(['inbox.ses_events_topic_arn' => $topic]);

        $bea = $this->contact('Bea Buyer', 'bea@buyer.test');
        $gone = $this->contact('Gone Person', 'gone@nowhere.test');
        foreach ([$bea, $gone] as $c) {
            ContactConsent::query()->create(['contact_id' => $c->id, 'purpose' => 'marketing', 'channel' => null, 'source' => 'manual', 'given_at' => now()]);
        }
        $newsletter = Newsletter::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'kind' => 'one_off', 'subject' => 'Hi', 'status' => 'scheduled', 'scheduled_at' => now(),
            'blocks' => [['type' => 'text', 'text' => 'Hi']], 'audience' => ['groups' => ['buyer'], 'tag' => null, 'everyone' => false]]);
        app(Newsletters::class)->deliver($newsletter);
        Mail::assertSent(CampaignEmail::class, fn ($m) => $m->headers()->text['X-Soldly-Ref'] === DB::table('newsletter_recipients')->where('contact_id', $bea->id)->value('token'));
        $goneRef = (string) DB::table('newsletter_recipients')->where('contact_id', $gone->id)->value('token');

        $post = function (array $notice) use ($key, $certUrl, $topic) {
            $message = ['Type' => 'Notification', 'Message' => (string) json_encode($notice), 'MessageId' => uniqid(), 'Timestamp' => now()->toIso8601String(), 'TopicArn' => $topic,
                'SignatureVersion' => '2', 'SigningCertURL' => $certUrl];
            $string = '';
            foreach (['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'] as $k) {
                if (isset($message[$k])) {
                    $string .= $k."\n".$message[$k]."\n";
                }
            }
            openssl_sign($string, $signature, $key, OPENSSL_ALGO_SHA256);
            $message['Signature'] = base64_encode($signature);

            return $this->call('POST', 'http://'.config('soldly.domains.platform', 'soldly.test').'/webhooks/inbound/ses-events', [], [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode($message));
        };
        $post(['notificationType' => 'Bounce', 'bounce' => ['bounceType' => 'Permanent', 'bouncedRecipients' => [['emailAddress' => 'Gone@Nowhere.test']]],
            'mail' => ['messageId' => 'x', 'headers' => [['name' => 'X-Soldly-Ref', 'value' => $goneRef]]]])->assertJson(['result' => 'bounce']);
        $post(['notificationType' => 'Complaint', 'complaint' => ['complainedRecipients' => [['emailAddress' => 'bea@buyer.test']]], 'mail' => ['messageId' => 'y']])->assertJson(['result' => 'complaint']);
        $post(['notificationType' => 'Bounce', 'bounce' => ['bounceType' => 'Transient', 'bouncedRecipients' => [['emailAddress' => 'bea@buyer.test']]], 'mail' => []])->assertJson(['result' => 'soft_bounce']);

        $this->assertNotNull($gone->refresh()->email_bounced_at);
        $this->assertNull($gone->opted_out_at);
        $this->assertNotNull($bea->refresh()->opted_out_at);
        $this->assertNull($bea->email_bounced_at);
        $this->assertSame(['sent' => 2, 'delivered' => 1, 'opened' => 0, 'clicked' => 0, 'unsubscribed' => 0, 'bounced' => 1, 'complaints' => 1], app(Newsletters::class)->report($newsletter));
        $this->postJson('http://'.config('soldly.domains.platform', 'soldly.test').'/webhooks/inbound/ses-events', ['Type' => 'Notification', 'TopicArn' => $topic])->assertForbidden(); // unsigned

        // Hard-bounced addresses get nothing more.
        $next = Newsletter::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'kind' => 'one_off', 'subject' => 'Again', 'status' => 'draft',
            'blocks' => [['type' => 'text', 'text' => 'Hi']], 'audience' => ['groups' => ['buyer'], 'tag' => null, 'everyone' => false]]);
        $this->assertSame(0, app(Newsletters::class)->audience($next)->count());
    }

    public function test_call_outcomes_update_the_pipeline_and_stop_follow_up_plans(): void
    {
        $vic = $this->contact('Vic Vendor', 'vic@x.test', '+61412999888');
        $plans = app(FollowUpPlans::class);
        $plan = $plans->save($this->agency, $this->principal, ['name' => 'Nurture', 'trigger' => 'manual', 'steps' => [['type' => 'wait', 'days' => 30], ['type' => 'task', 'title' => 'Call']]]);
        $enrolment = $plans->enrol($plan, $vic, $this->sam->id);
        $this->assertInstanceOf(PlanEnrolment::class, $enrolment);

        $this->actingAs($this->sam)->post("/agent/contacts/{$vic->id}/activities", ['kind' => 'call', 'outcome' => 'booked_appraisal', 'body' => 'Tuesday 4pm'])->assertSessionHasNoErrors();
        $this->assertSame(['stopped', 'Booked an appraisal (Sam Agent)'], [$enrolment->refresh()->status, $enrolment->stop_reason]);
        $deal = PipelineDeal::query()->where('contact_id', $vic->id)->sole();
        $this->assertSame(['appraisal_booked', $this->sam->id, 'Address to confirm'], [$deal->stage, $deal->agent_id, $deal->address]);

        // Another "booked appraisal" doesn't make a second deal; a "new" deal moves on instead.
        app(ContactWorkspace::class)->log($vic->refresh(), $this->sam, 'call', 'booked_appraisal', null);
        $this->assertSame(1, PipelineDeal::query()->where('contact_id', $vic->id)->count());
        $other = $this->contact('Ola Owner', 'ola@x.test');
        $new = new PipelineDeal(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'contact_id' => $other->id, 'name' => 'Ola', 'address' => '3 Hill Rd', 'source' => 'manual', 'stage' => 'new']);
        $new->save();
        app(ContactWorkspace::class)->log($other, $this->sam, 'call', 'booked_appraisal', null);
        $this->assertSame('appraisal_booked', $new->refresh()->stage);
    }
}
