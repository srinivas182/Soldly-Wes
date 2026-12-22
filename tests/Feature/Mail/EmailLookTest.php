<?php

namespace Tests\Feature\Mail;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Booking\Notifications\BookingNotice;
use App\Domain\Contact\Models\Contact;
use App\Domain\Identity\Notifications\EmailCodeNotification;
use App\Domain\Inspection\BuyerMessages;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Sprint 53.7 (owner, 22 Dec 2026): every email in the brand's look, personal, and in the agency's name to its customers. */
class EmailLookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array', 'soldly.brand.name' => 'Soldly', 'app.url' => 'https://soldsolo.com.au', 'mail.from.address' => 'no-reply@soldsolo.com.au']);
    }

    /** @return list<Email> */
    private function sent(): array
    {
        return array_values(array_map(fn ($m) => $m->getOriginalMessage(), iterator_to_array(Mail::mailer('array')->getSymfonyTransport()->messages())));
    }

    private function agency(): Agency
    {
        $agency = Agency::factory()->create(['name' => 'Harbour & Co Realty', 'email' => 'office@harbourco.com.au', 'licence_number' => 'NSW-1234']);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour & Co', 'slug' => 'harbour-co', 'primary_color' => '#1E3A5F']);

        return $agency;
    }

    public function test_people_are_greeted_by_name_in_the_platform_look(): void
    {
        $user = User::factory()->create(['name' => 'Sam Doyle']);
        $user->notify(new BookingNotice('Your booking', ['Line one.'], 'Open', 'https://soldsolo.com.au/x'));
        $html = (string) $this->sent()[0]->getHtmlBody();

        $this->assertStringContainsString('Hi Sam,', $html);
        $this->assertStringContainsString('https://soldsolo.com.au/icon-192.png', $html);
        $this->assertStringContainsString('The Soldly team', $html);
        $this->assertStringContainsString('Private-sale software for Australian agencies', $html);
        $this->assertStringNotContainsString('Regards', $html);

        Notification::route('mail', 'priya@example.com.au')->notifyNow(new EmailCodeNotification('482915', 15, 'signup', 'Priya Shah'));
        $code = (string) $this->sent()[1]->getHtmlBody();
        $this->assertStringContainsString('Hi Priya,', $code);
        $this->assertMatchesRegularExpression('/class="code"[^>]*>482915</', $code);
    }

    public function test_an_agencys_buyers_and_owners_get_its_name_look_and_reply_address(): void
    {
        $agency = $this->agency();
        $kim = Contact::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'name' => 'Kim Park', 'email' => 'kim@example.com.au', 'kind' => 'vendor', 'source' => 'booking']);
        app(BuyerMessages::class)->email($kim, new BookingNotice('Your appraisal is booked', ['It is booked.'], 'Move or cancel', 'https://harbour-co.soldsolo.com.au/b'));
        $email = $this->sent()[0];
        $html = (string) $email->getHtmlBody();

        $this->assertStringContainsString('Hi Kim,', $html);
        $this->assertStringContainsString('Harbour &amp; Co Realty', $html);
        $this->assertStringContainsString('The Harbour &amp; Co Realty team', $html);
        $this->assertStringContainsString('Licence NSW-1234 · Sent with Soldly', $html);
        $this->assertStringContainsString('#1E3A5F', $html); // the agency's colour on the button and the accent
        $this->assertStringNotContainsString('icon-192.png', $html);
        $this->assertSame('Harbour & Co Realty via Soldly', $email->getFrom()[0]->getName());
        $this->assertSame('office@harbourco.com.au', $email->getReplyTo()[0]->getAddress());
    }

    public function test_the_agencys_own_team_gets_the_platform_look(): void
    {
        $agency = $this->agency();
        $sam = User::factory()->memberOf($agency, AgencyRole::Agent)->create(['name' => 'Sam Doyle']);
        $listing = new Contact(['agency_id' => $agency->id, 'name' => 'Kim Park']); // a record of the agency's, carried by the email
        $sam->notifyNow(new class($listing) extends BookingNotice
        {
            public function __construct(public readonly Contact $about)
            {
                parent::__construct('New booking', ['Kim booked.']);
            }
        });
        $html = (string) $this->sent()[0]->getHtmlBody();

        $this->assertStringContainsString('Hi Sam,', $html);
        $this->assertStringContainsString('The Soldly team', $html);
        $this->assertStringNotContainsString('Sent with Soldly', $html);
    }
}
