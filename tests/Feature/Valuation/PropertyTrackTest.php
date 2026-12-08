<?php

namespace Tests\Feature\Valuation;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Shared\Consent\Consent;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\Models\PropertyTrack;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Domain\Valuation\Notifications\ConfirmPropertyTrack;
use App\Domain\Valuation\Notifications\MonthlyEstimate;
use App\Domain\Valuation\Notifications\TrackLinks;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PropertyTrackTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    private PriceEstimate $estimate;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['soldly.domains.house' => 'homes.soldly.test', 'valuation.estimators' => ['suburb_median'], 'valuation.address.driver' => 'suburbs']);
        $this->seed(StorefrontSeeder::class);

        $suburb = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC']);
        SuburbMedian::query()->create(['suburb_id' => $suburb->id, 'property_type' => 'house', 'median_price' => 1_000_000, 'period_end' => now()->subMonth()->toDateString(), 'source' => 'Test report']);

        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:'.$suburb->id, 'property_type' => 'house']);
        $this->estimate = PriceEstimate::query()->sole();
    }

    private function track(string $email = 'Kate@Example.test'): void
    {
        $this->post(self::HOUSE.'/estimate/'.$this->estimate->public_id.'/track', ['email' => $email, 'consent' => '1'])
            ->assertSessionHas('status', 'track-check-email');
    }

    public function test_signing_up_needs_consent_and_sends_a_confirmation_email(): void
    {
        $this->post(self::HOUSE.'/estimate/'.$this->estimate->public_id.'/track', ['email' => 'kate@example.test'])->assertSessionHasErrors('consent');

        $this->track();

        $track = PropertyTrack::query()->sole();
        $this->assertSame('kate@example.test', $track->email);
        $this->assertFalse($track->isActive());
        Notification::assertSentTo($track, ConfirmPropertyTrack::class);
        $this->assertStringStartsWith('http://homes.soldly.test/track/', TrackLinks::confirm($track));
        $this->assertSame(0, Consent::query()->count());
    }

    public function test_signing_up_twice_does_not_duplicate(): void
    {
        $this->track();
        $this->track('kate@example.test');

        $this->assertSame(1, PropertyTrack::query()->count());
    }

    public function test_confirming_starts_monthly_updates_and_records_consent(): void
    {
        $this->track();
        $track = PropertyTrack::query()->sole();

        $this->get(self::HOUSE.'/track/'.$track->token.'/confirm')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('storefront/track-status')
            ->where('state', 'confirmed'));

        $track->refresh();
        $this->assertTrue($track->isActive());
        $this->assertTrue($track->next_send_at?->between(now()->addDays(27), now()->addDays(32)));
        $consent = Consent::query()->sole();
        $this->assertSame('property_tracking', $consent->purpose);
        $this->assertSame('kate@example.test', $consent->email);
        $this->assertSame(config('consent.property_tracking.text'), $consent->wording);
    }

    public function test_one_click_stop_ends_updates_and_withdraws_consent(): void
    {
        $this->track();
        $track = PropertyTrack::query()->sole();
        $this->get(self::HOUSE.'/track/'.$track->token.'/confirm');

        $this->get(self::HOUSE.'/track/'.$track->token.'/stop')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'stopped'));

        $this->assertFalse($track->refresh()->isActive());
        $this->assertNotNull(Consent::query()->sole()->withdrawn_at);

        // Confirming again after stopping does not restart anything.
        $this->get(self::HOUSE.'/track/'.$track->token.'/confirm')->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'stopped'));
    }

    public function test_bad_tokens_get_not_found(): void
    {
        $this->get(self::HOUSE.'/track/short/confirm')->assertNotFound();
        $this->get(self::HOUSE.'/track/'.str_repeat('x', 48).'/stop')->assertNotFound();
    }

    public function test_monthly_command_sends_due_confirmed_tracks_only(): void
    {
        $this->track('due@example.test');
        $this->track('unconfirmed@example.test');
        $this->track('later@example.test');

        $due = PropertyTrack::query()->where('email', 'due@example.test')->sole();
        $due->forceFill(['confirmed_at' => now()->subMonth(), 'next_send_at' => now()->subMinute()])->save();
        PropertyTrack::query()->where('email', 'later@example.test')->sole()->forceFill(['confirmed_at' => now(), 'next_send_at' => now()->addDays(10)])->save();

        $this->artisan('soldly:tracks:send')->expectsOutput('Sent 1 monthly estimates.')->assertSuccessful();

        Notification::assertSentTo($due, MonthlyEstimate::class, fn (MonthlyEstimate $n) => $n->estimate->mid === 1000000);
        Notification::assertSentTimes(MonthlyEstimate::class, 1);
        $due->refresh();
        $this->assertNotNull($due->last_sent_at);
        $this->assertTrue($due->next_send_at?->isFuture());
    }
}
