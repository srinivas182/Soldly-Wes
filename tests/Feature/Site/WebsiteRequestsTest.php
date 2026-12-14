<?php

namespace Tests\Feature\Site;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Site\Requests\Notifications\WebsiteRequestUpdate;
use App\Domain\Site\Requests\WebsiteAddon;
use App\Domain\Site\Requests\WebsiteChangeRequest;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 30.4: paid website change requests, and finished changes sold to other agencies as add-ons. */
class WebsiteRequestsTest extends BillingTestCase
{
    private Agency $agency;

    private User $principal;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('public');
        config(['soldly.contact.enquiries_email' => 'hq@soldly.test']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_web'])]);
    }

    private function ask(): WebsiteChangeRequest
    {
        $this->actingAs($this->principal)->post('/agency/website/requests', [
            'title' => 'Add a careers page',
            'details' => 'A page listing open roles, with a form to apply.',
            'page' => '/careers',
            'urgent' => true,
            'screenshot' => UploadedFile::fake()->image('idea.png'),
        ])->assertSessionHas('status', 'request-sent');

        return WebsiteChangeRequest::query()->latest('id')->firstOrFail();
    }

    public function test_the_full_journey_from_request_to_done(): void
    {
        $request = $this->ask();
        $this->assertSame('requested', $request->status);
        $this->assertTrue($request->urgent);
        Storage::disk('public')->assertExists((string) $request->screenshot_path);
        Notification::assertSentOnDemand(WebsiteRequestUpdate::class, fn (WebsiteRequestUpdate $n, array $channels, object $notifiable) => $n->event === 'received' && $notifiable->routes['mail'] === 'hq@soldly.test');

        $this->actingAs($this->admin)->put("/admin/website-requests/{$request->public_id}/quote", ['price' => '450', 'days' => 5, 'note' => 'Includes the form.'])
            ->assertSessionHas('status', 'request-quoted');
        $this->assertSame(45000, $request->refresh()->quote_cents);
        Notification::assertSentTo($this->principal, WebsiteRequestUpdate::class, fn (WebsiteRequestUpdate $n) => $n->event === 'quoted');

        // Work can't start before it's paid.
        $this->actingAs($this->admin)->post("/admin/website-requests/{$request->public_id}/start")->assertSessionHasErrors(['request']);

        $this->actingAs($this->principal)->withHeader('X-Inertia', 'true')->post("/agency/website/requests/{$request->public_id}/pay")
            ->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/pay/cs_web');
        $this->flushHeaders();
        $order = Order::query()->sole();
        $this->assertSame(OrderKind::WebsiteWork, $order->kind);
        $this->assertSame(49500, $order->total_cents); // the $450 quote + GST (Sprint 38.6)
        $this->assertNull($order->stripe_account);
        $this->assertNull($order->issuerAgency()); // Soldly invoices the agency
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/sessions') && ! $r->hasHeader('Stripe-Account'));

        app(Payments::class)->markPaid($order, 'pi_1', 'card');
        $this->assertSame('paid', $request->refresh()->status);
        Notification::assertSentOnDemand(WebsiteRequestUpdate::class, fn (WebsiteRequestUpdate $n) => $n->event === 'paid');
        $this->assertTrue(Invoice::query()->where('order_id', $order->id)->exists());

        $this->actingAs($this->admin)->post("/admin/website-requests/{$request->public_id}/start")->assertSessionHas('status', 'request-started');
        $this->actingAs($this->admin)->post("/admin/website-requests/{$request->public_id}/done", ['note' => 'Live at /careers.'])->assertSessionHas('status', 'request-done');
        $this->assertSame('done', $request->refresh()->status);
        Notification::assertSentTo($this->principal, WebsiteRequestUpdate::class, fn (WebsiteRequestUpdate $n) => $n->event === 'done');

        $this->actingAs($this->principal)->get('/agency/website/requests')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/website-requests')
            ->where('requests.0.status', 'done')
            ->where('requests.0.done_note', 'Live at /careers.'));
        $this->actingAs($this->principal)->get('/agency/billing')->assertInertia(fn (AssertableInertia $page) => $page->has('invoices', 1));
    }

    public function test_a_finished_change_is_sold_to_other_agencies_as_an_add_on(): void
    {
        $request = $this->ask();
        $request->forceFill(['status' => 'done', 'quote_cents' => 45000])->save();

        $this->actingAs($this->admin)->post("/admin/website-requests/{$request->public_id}/addon", ['name' => 'Careers page', 'summary' => 'Open roles with an apply form.', 'price' => '299'])
            ->assertSessionHas('status', 'addon-created');
        $addon = WebsiteAddon::query()->sole();
        $this->assertSame(29900, $addon->price_cents);

        $other = Agency::factory()->create();
        $boss = User::factory()->memberOf($other, AgencyRole::Principal)->create();
        $this->actingAs($boss)->get('/agency/website/requests')->assertInertia(fn (AssertableInertia $page) => $page->where('addons.0.name', 'Careers page')->where('addons.0.owned', false));

        $this->actingAs($boss)->withHeader('X-Inertia', 'true')->post("/agency/website/addons/{$addon->id}/buy")->assertStatus(409);
        $this->flushHeaders();
        $bought = WebsiteChangeRequest::query()->where('agency_id', $other->id)->sole();
        $this->assertSame('quoted', $bought->status);
        $this->assertSame($addon->id, $bought->website_addon_id);
        app(Payments::class)->markPaid(Order::query()->where('agency_id', $other->id)->sole(), 'pi_2', 'card');
        $this->assertSame('paid', $bought->refresh()->status);

        $this->actingAs($boss)->post("/agency/website/addons/{$addon->id}/buy")->assertSessionHasErrors(['addon']);
        $this->actingAs($this->admin)->get('/admin/website-requests')->assertInertia(fn (AssertableInertia $page) => $page->where('addons.0.sold', 1));
    }

    public function test_agencies_see_and_pay_only_their_own_requests(): void
    {
        $request = $this->ask();
        $request->forceFill(['status' => 'quoted', 'quote_cents' => 1000])->save();
        $other = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create();

        $this->actingAs($other)->post("/agency/website/requests/{$request->public_id}/pay")->assertNotFound();
        $this->actingAs($other)->get('/agency/website/requests')->assertInertia(fn (AssertableInertia $page) => $page->has('requests', 0));
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agency/website/requests')->assertForbidden();
    }

    public function test_hq_can_decline_and_the_agency_can_cancel_before_paying(): void
    {
        $request = $this->ask();
        $this->actingAs($this->admin)->post("/admin/website-requests/{$request->public_id}/decline", [])->assertSessionHasErrors(['reason']);
        $this->actingAs($this->admin)->post("/admin/website-requests/{$request->public_id}/decline", ['reason' => 'Our builder can do this: use the Team section.'])
            ->assertSessionHas('status', 'request-declined');
        $this->assertSame('declined', $request->refresh()->status);
        Notification::assertSentTo($this->principal, WebsiteRequestUpdate::class, fn (WebsiteRequestUpdate $n) => $n->event === 'declined');

        $second = $this->ask();
        $this->actingAs($this->principal)->post("/agency/website/requests/{$second->public_id}/cancel")->assertSessionHas('status', 'request-cancelled');
        $this->assertSame('cancelled', $second->refresh()->status);
    }

    public function test_requests_are_validated(): void
    {
        $this->actingAs($this->principal)->post('/agency/website/requests', ['title' => '', 'details' => ''])
            ->assertSessionHasErrors(['title' => 'Say in a few words what you want changed.', 'details' => 'Describe the change, so we can quote it.']);
        $this->actingAs($this->principal)->get('/admin/website-requests')->assertForbidden();
    }
}
