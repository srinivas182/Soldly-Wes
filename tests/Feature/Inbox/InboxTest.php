<?php

namespace Tests\Feature\Inbox;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Mail\ConversationMessageMail;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inbox\Notifications\BuyerMessageReceived;
use App\Domain\Inbox\Notifications\BuyerWaiting;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Notifications\ListingEnquiryReceived;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class InboxTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'inbox.inbound_domain' => 'in.soldly.test', 'mail.from.address' => 'hello@soldly.test']);
        Http::preventStrayRequests();
        Notification::fake();
        Mail::fake();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'email' => 'kate@home.test']);
    }

    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'listed_at' => now(),
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', ...$attributes]);
    }

    private function enquire(Listing $listing, string $email = 'bea@buyer.test', string $message = 'Is it still available?', EnquirySource $source = EnquirySource::Storefront): Enquiry
    {
        return app(ListingEnquiries::class)->receive($listing, ['name' => 'Bea Buyer', 'email' => $email, 'phone' => '0412 345 678', 'message' => $message], $source);
    }

    public function test_every_enquiry_becomes_a_conversation_with_one_contact(): void
    {
        $listing = $this->listing(['lead_agent_id' => $this->agent->id]);
        $this->enquire($listing);
        $this->enquire($listing, 'BEA@buyer.test', 'Can I see it Saturday?', EnquirySource::Domain);

        $contact = Contact::query()->sole();
        $this->assertSame('+61412345678', $contact->mobile);
        $conversation = Conversation::query()->sole();
        $this->assertSame($this->agent->id, $conversation->assigned_to);
        $this->assertSame('open', $conversation->status);
        $this->assertNotNull($conversation->waiting_since);
        $this->assertSame(['web', 'portal'], $conversation->messages()->orderBy('id')->pluck('channel')->all());

        Notification::assertSentTo($this->agent, ListingEnquiryReceived::class, function (ListingEnquiryReceived $n) use ($conversation) {
            $mail = $n->toMail($this->agent);

            return $mail->replyTo[0][0] === "c-{$conversation->reply_token}@in.soldly.test" && str_contains((string) $mail->actionUrl, '/agent/inbox/'.$conversation->id);
        });
    }

    public function test_a_private_seller_replies_from_soldly_without_showing_their_email(): void
    {
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now(), 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095']);
        $this->enquire($listing);
        $conversation = Conversation::query()->sole();
        $this->assertSame($this->seller->id, $conversation->owner_user_id);

        $this->actingAs($this->seller)->get('/seller/inbox')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('inbox')->has('conversations', 1)->where('conversations.0.name', 'Bea Buyer')->where('counts.open', 1));
        $this->actingAs($this->seller)->get('/seller/inbox/'.$conversation->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('current.messages.0.body', 'Is it still available?')
            ->where('savedReplies.0.title', 'Still available')
            ->where('savedReplies.0.filled', fn (string $text) => str_starts_with($text, "Hi Bea,\n\nThanks for asking about")));

        $this->actingAs($this->seller)->post("/seller/inbox/{$conversation->id}/reply", ['body' => 'Yes, it is. Come on Saturday.', 'channel' => 'email'])->assertSessionHasNoErrors();

        Mail::assertSent(ConversationMessageMail::class, function (ConversationMessageMail $mail) use ($conversation, $listing) {
            $envelope = $mail->envelope();

            return $mail->hasTo('bea@buyer.test')
                && $envelope->from?->name === 'Seller of '.$listing->displayAddress().' via SoldSolo'
                && $envelope->from->address === 'hello@soldly.test'
                && $envelope->replyTo[0]->address === "c-{$conversation->reply_token}@in.soldly.test"
                && ! str_contains($mail->render(), 'kate@home.test');
        });
        $conversation->refresh();
        $this->assertSame('waiting', $conversation->status);
        $this->assertNull($conversation->waiting_since);
        $this->assertNotNull($conversation->first_replied_at);
        $this->assertSame('sent', Message::query()->where('direction', 'out')->sole()->status);
        $this->assertNotNull(Enquiry::acrossAgencies()->sole()->first_replied_at);
    }

    public function test_people_only_see_their_own_conversations(): void
    {
        $mine = $this->listing(['lead_agent_id' => $this->agent->id]);
        $this->enquire($mine);
        $other = $this->listing();
        $this->enquire($other, 'cal@buyer.test');
        $sellerListing = Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()]);
        $this->enquire($sellerListing, 'dee@buyer.test');
        [$a, $b, $c] = Conversation::query()->orderBy('id')->get()->all();

        $this->actingAs($this->agent)->get('/agent/inbox?status=all')->assertInertia(fn (AssertableInertia $page) => $page->has('conversations', 1)->where('conversations.0.id', $a->id));
        $this->actingAs($this->agent)->get('/agent/inbox/'.$b->id)->assertNotFound();
        // Principals see the agency's, but not the private seller's conversations on their storefront.
        $this->actingAs($this->principal)->get('/agency/inbox?status=all')->assertInertia(fn (AssertableInertia $page) => $page->has('conversations', 2));
        $this->actingAs($this->principal)->get('/agency/inbox/'.$c->id)->assertNotFound();
        $this->actingAs($this->seller)->get('/seller/inbox/'.$a->id)->assertNotFound();

        $this->actingAs($this->principal)->patch('/agency/inbox/'.$b->id, ['assigned_to' => $this->agent->id, 'status' => 'done']);
        $this->assertSame([$this->agent->id, 'done'], [$b->fresh()?->assigned_to, $b->fresh()?->status]);
        $this->actingAs($this->principal)->patch('/agency/inbox/'.$b->id, ['assigned_to' => User::factory()->create()->id])->assertSessionHasErrors('assigned_to');

        $this->actingAs($this->agent)->post('/agent/inbox/'.$a->id.'/note', ['body' => 'Called her; keen.']);
        $this->assertSame('note', Message::query()->latest('id')->firstOrFail()->direction);
        Mail::assertNothingSent();
    }

    public function test_buyers_waiting_past_the_target_are_flagged_in_business_hours(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00', 'Australia/Sydney'));
        $listing = $this->listing();
        $this->enquire($listing);
        $this->agency->forceFill(['response_target_minutes' => 30])->save();

        $this->travel(20)->minutes();
        $this->artisan('soldly:inbox:nudge');
        Notification::assertNotSentTo($this->principal, BuyerWaiting::class);

        $this->travel(15)->minutes();
        $this->artisan('soldly:inbox:nudge');
        Notification::assertSentTo($this->principal, BuyerWaiting::class);
        $this->artisan('soldly:inbox:nudge');
        Notification::assertSentToTimes($this->principal, BuyerWaiting::class, 1);

        $this->actingAs($this->principal)->put('/agency/inbox-target', ['minutes' => 10])->assertSessionHas('status');
        $this->assertSame(10, $this->agency->fresh()?->response_target_minutes);
        Carbon::setTestNow();
    }

    public function test_saved_replies_can_be_added_and_used(): void
    {
        $this->actingAs($this->principal)->post('/agency/saved-replies', ['title' => 'Price guide', 'body' => 'Hi {buyer_first_name}, the guide for {address} is $1.4m.']);
        $listing = $this->listing();
        $this->enquire($listing);
        $conversation = Conversation::query()->sole();

        $this->actingAs($this->principal)->get('/agency/inbox/'.$conversation->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('savedReplies', 1)->where('savedReplies.0.filled', 'Hi Bea, the guide for '.$listing->displayAddress().' is $1.4m.'));
    }

    public function test_a_buyer_message_notifies_the_seller_with_a_reply_address(): void
    {
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()]);
        $this->enquire($listing);
        $conversation = Conversation::query()->sole();
        app(Inbox::class)->receive($conversation, 'Following up!', 'email');

        Notification::assertSentTo($this->seller, BuyerMessageReceived::class, fn (BuyerMessageReceived $n) => $n->toMail($this->seller)->replyTo[0][0] === $conversation->replyAddress());
    }
}
