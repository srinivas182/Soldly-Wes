<?php

declare(strict_types=1);

namespace Tests\Feature\Listing;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Live\LiveNotice;
use App\Domain\Listing\Live\SendLiveText;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\Notifications\ListingReviewed;
use App\Domain\Listing\Review\ReviewStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 71.4 (Wes's minutes, point 5): "Your listing is live" on the seller's home, by email and by text. */
class ListingLiveTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = User::factory()->create(['name' => 'Hannah Price', 'phone' => '0412 000 111', 'signed_up_as' => 'seller']);
    }

    private function liveListing(?Carbon $approvedAt = null): Listing
    {
        $listing = Listing::factory()->complete()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active]);
        ListingReview::query()->create([
            'listing_id' => $listing->id, 'status' => ReviewStatus::Approved, 'submitted_at' => now()->subDay(), 'due_at' => now(),
            'reviewed_at' => $approvedAt ?? now(),
        ]);

        return $listing;
    }

    public function test_the_seller_sees_it_is_live_until_they_close_it(): void
    {
        $listing = $this->liveListing();

        $this->actingAs($this->seller)->get('/seller')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listings.0.live.address', $listing->displayAddress())
            ->where('listings.0.live.open_home_url', '/seller/inspections')
            ->where('listings.0.live.sign_url', "/seller/listings/{$listing->public_id}/edit#marketing")
            ->has('listings.0.live.url')
            ->has('listings.0.live.portals'));

        $this->actingAs($this->seller)->post("/seller/listings/{$listing->public_id}/live-seen")->assertRedirect();
        $this->assertNotNull($listing->refresh()->live_seen_at);
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page->where('listings.0.live', null));
    }

    public function test_it_is_not_shown_for_old_approvals_drafts_or_someone_else(): void
    {
        $old = $this->liveListing(now()->subDays(LiveNotice::DAYS + 1));
        $this->assertNull(app(LiveNotice::class)->panel($old, ListingReview::query()->where('listing_id', $old->id)->first()));

        $draft = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Draft]);
        $this->assertNull(app(LiveNotice::class)->panel($draft, null));

        $other = User::factory()->create(['signed_up_as' => 'seller']);
        $this->actingAs($other)->post("/seller/listings/{$old->public_id}/live-seen")->assertNotFound();
    }

    public function test_approval_emails_the_next_steps_and_texts_the_seller(): void
    {
        Notification::fake();
        Queue::fake();
        $listing = Listing::factory()->complete()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active]);
        $review = ListingReview::query()->create(['listing_id' => $listing->id, 'status' => ReviewStatus::Approved, 'submitted_at' => now(), 'due_at' => now(), 'reviewed_at' => now()]);

        $mail = (new ListingReviewed($review))->toMail($this->seller);
        $this->assertSame("Your listing for {$listing->displayAddress()} is live", $mail->subject);
        $this->assertSame('Hi Hannah,', $mail->greeting);
        $this->assertContains('3. Print your QR sign for the front of the house.', $mail->introLines);

        // The text: sent by the job, and only while the listing is still live.
        config(['messaging.twilio.account_sid' => 'AC1', 'messaging.twilio.auth_token' => 't', 'messaging.twilio.sms_from' => '+61400000000']);
        Http::fake(['*' => Http::response(['sid' => 'SM1', 'status' => 'queued'])]);
        $this->travelTo(Carbon::parse('2027-01-04 10:00', 'Australia/Sydney'));
        (new SendLiveText($listing->id))->handle(app(LiveNotice::class));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/Messages.json') && $r['To'] === '+61412000111'
            && str_contains((string) $r['Body'], "Your listing for {$listing->displayAddress()} is live"));

        $listing->forceFill(['status' => ListingStatus::Withdrawn])->save();
        Http::fake(['*' => Http::response(['sid' => 'SM2', 'status' => 'queued'])]);
        (new SendLiveText($listing->id))->handle(app(LiveNotice::class));
        Http::assertNothingSent();
    }
}
