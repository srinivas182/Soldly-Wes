<?php

namespace Tests\Feature\Seller;

use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\Notifications\FinishYourListing;
use App\Domain\Shared\Consent\Consent;
use App\Domain\Shared\Consent\ConsentRecorder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SellerReminderTest extends TestCase
{
    use RefreshDatabase;

    private function seller(bool $marketing, int $hoursAgo = 30, bool $touched = false): User
    {
        $this->travel(-$hoursAgo)->hours();
        $user = User::factory()->create();
        $listing = Listing::factory()->create(['seller_id' => $user->id, 'agency_id' => null]);
        if ($marketing) {
            app(ConsentRecorder::class)->record('marketing', 'test', null, $user->id, $user->email);
        }
        $this->travelBack();

        if ($touched) {
            $listing->forceFill(['headline' => 'Edited'])->save();
        }

        return $user;
    }

    public function test_reminds_opted_in_sellers_once_after_a_day(): void
    {
        Notification::fake();
        $remind = $this->seller(true);
        $noConsent = $this->seller(false);
        $tooNew = $this->seller(true, 5);
        $busy = $this->seller(true, 30, true);

        $this->artisan('soldly:sellers:remind')->expectsOutput('Sent 1 reminders.')->assertSuccessful();
        $this->artisan('soldly:sellers:remind')->expectsOutput('Sent 0 reminders.');

        Notification::assertSentTo($remind, FinishYourListing::class);
        Notification::assertNotSentTo([$noConsent, $tooNew, $busy], FinishYourListing::class);
    }

    public function test_one_click_unsubscribe_withdraws_marketing(): void
    {
        $user = $this->seller(true);

        $this->get(URL::signedRoute('email.unsubscribe', ['user' => $user->id]))->assertOk();
        $this->assertNotNull(Consent::query()->where('user_id', $user->id)->value('withdrawn_at'));

        $this->get(route('email.unsubscribe', ['user' => $user->id]))->assertForbidden();
    }
}
