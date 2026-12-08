<?php

namespace Tests\Feature\Platform;

use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Domain\Marketing\Notifications\NewEnquiryReceived;
use App\Domain\Shared\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EnquiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function partner(array $overrides = []): array
    {
        return [
            'type' => 'partner',
            'name' => 'Jess Taylor',
            'email' => 'jess@northbank.test',
            'phone' => '0412 345 678',
            'agency_name' => 'Northbank Property',
            'offices' => 2,
            'state' => 'VIC',
            'message' => 'Interested in the pro plan (free trial).',
            ...$overrides,
        ];
    }

    public function test_agency_demo_request_is_saved_and_the_team_is_emailed(): void
    {
        config(['soldly.contact.enquiries_email' => 'sales@soldly.test']);

        $this->from('/demo')->post('/enquiries', $this->partner())
            ->assertRedirect('/demo')
            ->assertSessionHas('status', 'enquiry-sent');

        $enquiry = PartnerEnquiry::query()->sole();
        $this->assertSame(EnquiryType::Partner, $enquiry->type);
        $this->assertSame(EnquiryStatus::New, $enquiry->status);
        $this->assertSame('Northbank Property', $enquiry->agency_name);
        $this->assertNotNull($enquiry->ip_address);

        Notification::assertSentTo(
            new AnonymousNotifiable,
            NewEnquiryReceived::class,
            fn (NewEnquiryReceived $n, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'sales@soldly.test'
                && $n->enquiry->is($enquiry),
        );
    }

    public function test_the_audit_trail_records_the_enquiry_without_contact_details(): void
    {
        $this->post('/enquiries', $this->partner());

        $log = AuditLog::query()->where('event', 'partner_enquiry.created')->sole();
        $values = (array) $log->new_values;
        $this->assertSame('Northbank Property', $values['agency_name']);
        $this->assertArrayNotHasKey('email', $values);
        $this->assertArrayNotHasKey('phone', $values);
    }

    public function test_agency_requests_need_a_phone_and_agency_name(): void
    {
        $this->post('/enquiries', $this->partner(['phone' => '', 'agency_name' => '']))
            ->assertSessionHasErrors(['phone', 'agency_name']);

        $this->assertDatabaseCount('partner_enquiries', 0);
    }

    public function test_general_questions_need_a_message_but_not_a_phone(): void
    {
        $this->post('/enquiries', ['type' => 'general', 'name' => 'Kate', 'email' => 'kate@example.test'])
            ->assertSessionHasErrors(['message'])
            ->assertSessionDoesntHaveErrors(['phone', 'agency_name']);

        $this->post('/enquiries', ['type' => 'general', 'name' => 'Kate', 'email' => 'kate@example.test', 'message' => 'How does it work?'])
            ->assertSessionHas('status', 'enquiry-sent');

        $this->assertSame(EnquiryType::General, PartnerEnquiry::query()->sole()->type);
    }

    public function test_invalid_details_are_rejected(): void
    {
        $this->post('/enquiries', $this->partner(['email' => 'not-an-email', 'state' => 'XX', 'type' => 'spam', 'phone' => 'call me']))
            ->assertSessionHasErrors(['email', 'state', 'type', 'phone']);
    }

    public function test_bots_that_fill_the_hidden_field_are_ignored_quietly(): void
    {
        $this->post('/enquiries', $this->partner(['website' => 'http://spam.test']))
            ->assertSessionHas('status', 'enquiry-sent');

        $this->assertDatabaseCount('partner_enquiries', 0);
        Notification::assertNothingSent();
    }

    public function test_bot_check_is_enforced_when_configured(): void
    {
        config(['services.turnstile.secret_key' => 'secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);

        $this->post('/enquiries', $this->partner(['cf-turnstile-response' => 'bad']))
            ->assertSessionHasErrors(['cf-turnstile-response']);
        $this->assertDatabaseCount('partner_enquiries', 0);

        $this->post('/enquiries', $this->partner(['cf-turnstile-response' => 'good']))
            ->assertSessionHas('status', 'enquiry-sent');
        $this->assertDatabaseCount('partner_enquiries', 1);
    }

    public function test_missing_bot_token_is_rejected_when_configured(): void
    {
        config(['services.turnstile.secret_key' => 'secret']);
        Http::fake();

        $this->post('/enquiries', $this->partner())->assertSessionHasErrors(['cf-turnstile-response']);
        Http::assertNothingSent();
    }

    public function test_public_forms_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/enquiries', $this->partner(['email' => "agent{$i}@example.test"]))->assertRedirect();
        }

        $this->post('/enquiries', $this->partner())->assertStatus(429);
        $this->assertDatabaseCount('partner_enquiries', 5);
    }
}
