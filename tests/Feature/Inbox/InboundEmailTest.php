<?php

namespace Tests\Feature\Inbox;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Email\MimeMessage;
use App\Domain\Inbox\Mail\ConversationMessageMail;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

class InboundEmailTest extends TestCase
{
    use RefreshDatabase;

    private const TOPIC = 'arn:aws:sns:ap-southeast-2:123456789012:soldly-inbound';

    private const CERT_URL = 'https://sns.ap-southeast-2.amazonaws.com/SimpleNotificationService-test.pem';

    private OpenSSLAsymmetricKey $key;

    private Listing $listing;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test', 'inbox.sns_topic_arn' => self::TOPIC, 'mail.from.address' => 'hello@soldly.test',
            'inbox.s3.key' => 'AKIA', 'inbox.s3.secret' => 'secret']);
        Notification::fake();
        Mail::fake();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        $this->key = $key;
        $csr = openssl_csr_new(['commonName' => 'sns.amazonaws.com'], $key);
        $this->assertNotFalse($csr);
        $cert = openssl_csr_sign($csr, null, $key, 1);
        $this->assertNotFalse($cert);
        openssl_x509_export($cert, $pem);
        Http::fake([
            self::CERT_URL => Http::response($pem),
            'soldly-mail.s3.ap-southeast-2.amazonaws.com/*' => Http::response($this->raw('Big email body from the buyer.', 'bea@buyer.test', 'c-'.str_repeat('a', 24).'@in.soldly.test')),
            'sns.ap-southeast-2.amazonaws.com/?Action=ConfirmSubscription*' => Http::response('ok'),
        ]);
        $agency = Agency::factory()->create();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $this->seller = User::factory()->create(['email' => 'kate@home.test']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()]);
    }

    private function raw(string $body, string $from, string $to, array $headers = []): string
    {
        $extra = implode("\r\n", array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($headers), $headers));

        return "From: Bea Buyer <{$from}>\r\nTo: {$to}\r\nSubject: Re: your listing\r\nMessage-ID: <".uniqid()."@mail.test>\r\n".($extra !== '' ? $extra."\r\n" : '')
            ."Content-Type: text/plain; charset=utf-8\r\n\r\n{$body}\r\n";
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function signed(array $message): array
    {
        $message += ['MessageId' => uniqid(), 'Timestamp' => now()->toIso8601String(), 'TopicArn' => self::TOPIC, 'SignatureVersion' => '2', 'SigningCertURL' => self::CERT_URL];
        $keys = $message['Type'] === 'Notification' ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'] : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
        $string = '';
        foreach ($keys as $k) {
            if (isset($message[$k])) {
                $string .= $k."\n".$message[$k]."\n";
            }
        }
        openssl_sign($string, $signature, $this->key, OPENSSL_ALGO_SHA256);
        $message['Signature'] = base64_encode($signature);

        return $message;
    }

    /**
     * @param  list<string>  $to
     */
    private function deliver(string $raw, array $to, ?string $id = null): TestResponse
    {
        $notice = ['notificationType' => 'Received', 'mail' => ['messageId' => $id ?? uniqid(), 'destination' => $to], 'receipt' => ['recipients' => $to, 'action' => ['type' => 'SNS', 'encoding' => 'BASE64']], 'content' => base64_encode($raw)];

        return $this->postJson('http://'.config('soldly.domains.platform', 'soldly.test').'/webhooks/inbound/email', $this->signed(['Type' => 'Notification', 'Message' => json_encode($notice)]));
    }

    private function conversation(): Conversation
    {
        app(ListingEnquiries::class)->receive($this->listing, ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'message' => 'Hi']);

        return Conversation::query()->sole();
    }

    public function test_a_buyers_email_reply_joins_the_conversation_without_the_quoted_history(): void
    {
        $c = $this->conversation();
        $body = "Saturday works for me.\r\n\r\nOn Tue, 8 Dec 2026 at 10:00, Seller via SoldSolo wrote:\r\n> Yes it is\r\n";
        $this->deliver($this->raw($body, 'bea@buyer.test', $c->replyAddress() ?? ''), [$c->replyAddress() ?? ''])->assertOk()->assertJsonPath('result.0', 'buyer_reply');

        $message = Message::query()->latest('id')->firstOrFail();
        $this->assertSame(['in', 'email', 'Saturday works for me.'], [$message->direction, $message->channel, $message->body]);
        $this->assertSame('open', $c->fresh()?->status);
    }

    public function test_reply_addresses_from_another_cell_still_thread_the_reply(): void
    {
        config(['cell.id' => '2']); // Sprint 49.2: c-<token>+c2@
        $c = $this->conversation();
        $this->assertStringContainsString('+c2@', (string) $c->replyAddress());
        $this->deliver($this->raw('Thanks!', 'bea@buyer.test', $c->replyAddress() ?? ''), [$c->replyAddress() ?? ''])->assertOk()->assertJsonPath('result.0', 'buyer_reply');
    }

    public function test_a_seller_answering_by_email_is_relayed_to_the_buyer(): void
    {
        $c = $this->conversation();
        $this->deliver($this->raw('Yes, come at 11.', 'kate@home.test', $c->replyAddress() ?? ''), [$c->replyAddress() ?? ''])->assertJsonPath('result.0', 'team_reply');

        Mail::assertSent(ConversationMessageMail::class, fn (ConversationMessageMail $m) => $m->hasTo('bea@buyer.test') && $m->message->body === 'Yes, come at 11.');
        $this->assertSame('waiting', $c->fresh()?->status);
    }

    public function test_portal_enquiry_emails_to_the_relay_address_become_enquiries(): void
    {
        $relay = 'listing-'.$this->listing->public_id.'@in.soldly.test';
        $body = "You have a new enquiry.\r\nName: Cal Buyer\r\nEmail: cal@buyer.test\r\nPhone: 0412 999 888\r\nMessage: What are the strata fees?\r\nThanks.\r\n";
        $raw = "From: view.com.au <enquiries@view.com.au>\r\nTo: {$relay}\r\nSubject: Enquiry\r\nMessage-ID: <abc@view>\r\nContent-Type: text/plain\r\n\r\n{$body}";
        $this->deliver($raw, [$relay], 'ses-1')->assertJsonPath('result.0', 'portal_enquiry');
        $this->deliver($raw, [$relay], 'ses-1')->assertJsonPath('result', 'duplicate');

        $enquiry = Enquiry::acrossAgencies()->sole();
        $this->assertSame([EnquirySource::OtherPortal, 'Cal Buyer', 'cal@buyer.test', '0412 999 888'], [$enquiry->source, $enquiry->name, $enquiry->email, $enquiry->phone]);
        $this->assertSame("What are the strata fees?\nThanks.", $enquiry->message);
        $this->assertSame('Portal (by email)', Message::query()->latest('id')->firstOrFail()->meta['source'] ?? null);
    }

    public function test_juwai_enquiries_in_chinese_are_tagged_and_translated(): void
    {
        $this->app->instance(AiClient::class, (new FakeAiClient)->push('Is it still for sale? Can I see it on Saturday?'));
        $relay = 'listing-'.$this->listing->public_id.'@in.soldly.test';
        $body = "您有一条新的询盘。\r\n姓名：王伟\r\n邮箱：wei@buyer.test\r\n电话：+86 138 0000 0000\r\n留言：请问还在出售吗？周六可以看房吗？\r\n";
        $raw = "From: Juwai <leads@juwai.com>\r\nTo: {$relay}\r\nSubject: =?UTF-8?B?".base64_encode('新询盘')."?=\r\nMessage-ID: <jw-1@juwai>\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($body));
        $this->deliver($raw, [$relay], 'ses-jw')->assertJsonPath('result.0', 'portal_enquiry');

        $enquiry = Enquiry::acrossAgencies()->sole();
        $this->assertSame([EnquirySource::Juwai, '王伟', 'wei@buyer.test', '+86 138 0000 0000'], [$enquiry->source, $enquiry->name, $enquiry->email, $enquiry->phone]);
        $this->assertSame("请问还在出售吗？周六可以看房吗？\n\nIn English (translated by SoldSolo's assistant):\nIs it still for sale? Can I see it on Saturday?", $enquiry->message);
    }

    public function test_bad_signatures_other_topics_and_automatic_replies_are_refused(): void
    {
        $c = $this->conversation();
        $payload = $this->signed(['Type' => 'Notification', 'Message' => json_encode(['notificationType' => 'Received'])]);
        $payload['Message'] = 'tampered';
        $this->postJson('http://'.config('soldly.domains.platform', 'soldly.test').'/webhooks/inbound/email', $payload)->assertForbidden();
        $other = $this->signed(['Type' => 'Notification', 'Message' => '{}', 'TopicArn' => 'arn:aws:sns:ap-southeast-2:1:other']);
        $this->postJson('http://'.config('soldly.domains.platform', 'soldly.test').'/webhooks/inbound/email', $other)->assertForbidden();
        $foreign = $this->signed(['Type' => 'Notification', 'Message' => '{}', 'SigningCertURL' => 'https://evil.test/cert.pem']);
        $this->postJson('http://'.config('soldly.domains.platform', 'soldly.test').'/webhooks/inbound/email', $foreign)->assertForbidden();

        $this->deliver($this->raw('I am away until Monday.', 'bea@buyer.test', $c->replyAddress() ?? '', ['Auto-Submitted' => 'auto-replied']), [$c->replyAddress() ?? ''])->assertJsonPath('result.0', 'ignored');
        $this->assertSame(1, Message::query()->count());
    }

    public function test_subscriptions_are_confirmed_and_large_emails_read_from_s3(): void
    {
        $this->postJson('http://'.config('soldly.domains.platform', 'soldly.test').'/webhooks/inbound/email', $this->signed([
            'Type' => 'SubscriptionConfirmation', 'Message' => 'confirm', 'Token' => 't', 'SubscribeURL' => 'https://sns.ap-southeast-2.amazonaws.com/?Action=ConfirmSubscription&Token=t',
        ]))->assertJsonPath('result', 'subscribed');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'ConfirmSubscription'));

        $c = $this->conversation();
        $c->forceFill(['reply_token' => str_repeat('a', 24)])->save();
        $notice = ['notificationType' => 'Received', 'mail' => ['messageId' => 's3-1'], 'receipt' => ['recipients' => [$c->replyAddress()], 'action' => ['type' => 'S3', 'bucketName' => 'soldly-mail', 'objectKey' => 'in/s3-1']]];
        $this->postJson('http://'.config('soldly.domains.platform', 'soldly.test').'/webhooks/inbound/email', $this->signed(['Type' => 'Notification', 'Message' => json_encode($notice)]))->assertJsonPath('result.0', 'buyer_reply');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'soldly-mail.s3.ap-southeast-2.amazonaws.com/in/s3-1') && str_starts_with((string) ($r->headers()['authorization'][0] ?? ''), 'AWS4-HMAC-SHA256'));
        $this->assertSame('Big email body from the buyer.', Message::query()->latest('id')->firstOrFail()->body);
    }

    public function test_mime_messages_are_read_from_multipart_html_and_encoded_parts(): void
    {
        $raw = "From: =?UTF-8?B?Qm/DqyBCdXllcg==?= <boe@buyer.test>\r\nSubject: Hi\r\nContent-Type: multipart/alternative; boundary=\"b1\"\r\n\r\n--b1\r\nContent-Type: text/html; charset=utf-8\r\n\r\n<p>Hello <b>there</b></p>\r\n--b1\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nHello th=\r\nere =E2=80=94 caf=C3=A9\r\n--b1--\r\n";
        $mail = MimeMessage::parse($raw);
        $this->assertSame('Hello there — café', $mail->text);
        $this->assertSame('Boë Buyer', MimeMessage::displayName($mail->header('from')));
        $this->assertSame('boe@buyer.test', MimeMessage::address($mail->header('from')));
        $html = MimeMessage::parse("Content-Type: text/html\r\n\r\n<div>One<br>Two &amp; three</div><style>x{}</style>");
        $this->assertSame("One\nTwo & three", $html->text);
    }
}
