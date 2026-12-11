<?php

namespace Tests\Feature\Billing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\InvoiceType;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Events\OrderPaid;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Invoices\InvoiceIssuer;
use App\Domain\Billing\Invoices\InvoicePdf;
use App\Domain\Billing\Jobs\ProcessStripeEvent;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Notifications\InvoiceIssued;
use App\Domain\Billing\Payments;
use App\Domain\Billing\Stripe\StripeEventRouter;
use App\Domain\Billing\Stripe\WebhookSignature;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

class PaymentsTest extends BillingTestCase
{
    public function test_gst_is_one_eleventh_of_gst_inclusive_prices(): void
    {
        $this->assertSame(11773, Gst::includedIn(129500));
        $this->assertSame(0, Gst::includedIn(129500, false));
        $this->assertSame('$1,295.00', Gst::dollars(129500));
    }

    public function test_webhook_signatures_are_checked(): void
    {
        $sig = new WebhookSignature;
        $header = WebhookSignature::sign('{"a":1}', 'secret', 1_000_000);

        $this->assertTrue($sig->valid('{"a":1}', $header, ['other', 'secret'], 1_000_100));
        $this->assertFalse($sig->valid('{"a":2}', $header, ['secret'], 1_000_100));
        $this->assertFalse($sig->valid('{"a":1}', $header, ['secret'], 1_000_000 + 301));
        $this->assertFalse($sig->valid('{"a":1}', null, ['secret']));
        $this->assertFalse($sig->valid('{"a":1}', $header, []));
    }

    public function test_checkout_is_created_on_the_right_stripe_account(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1'])]);
        $agency = Agency::factory()->create();
        $order = $this->order([['Essentials package', 69500], ['Signboard', 15000, true]], ['stripe_account' => 'acct_agency'], $agency);

        $url = app(Payments::class)->checkout($order, 'https://shop.test/done', 'https://shop.test/back', ['card', 'afterpay_clearpay']);

        $this->assertSame('https://checkout.stripe.com/c/pay/cs_1', $url);
        $this->assertSame('cs_1', $order->refresh()->stripe_checkout_session_id);
        Http::assertSent(function (HttpRequest $request) use ($order) {
            $data = $request->data();

            return $request->hasHeader('Stripe-Account', 'acct_agency')
                && $request->hasHeader('Authorization')
                && $data['mode'] === 'payment'
                && $data['client_reference_id'] === $order->public_id
                && $data['payment_method_types'] === ['card', 'afterpay_clearpay']
                && $data['line_items'][1]['price_data']['unit_amount'] === 15000
                && ! isset($data['payment_intent_data']['application_fee_amount']);
        });
    }

    public function test_free_orders_skip_payment(): void
    {
        Event::fake([OrderPaid::class]);
        Http::fake();
        $order = $this->order([['Free package', 0]]);

        $this->assertSame('https://shop.test/done', app(Payments::class)->checkout($order, 'https://shop.test/done', 'https://shop.test/back'));
        $this->assertSame(OrderStatus::Free, $order->refresh()->status);
        $this->assertSame(0, Invoice::query()->count());
        Http::assertNothingSent();
        Event::assertDispatched(OrderPaid::class);
    }

    public function test_a_paid_checkout_issues_a_numbered_tax_invoice_once(): void
    {
        Notification::fake();
        Event::fake([OrderPaid::class]);
        $order = $this->order([['Plus package', 129500], ['Floor plan', 9900, true]]);
        $session = ['id' => 'cs_1', 'mode' => 'payment', 'payment_status' => 'paid', 'client_reference_id' => $order->public_id, 'payment_intent' => 'pi_1', 'payment_method_types' => ['card']];

        $this->webhook('checkout.session.completed', $session)->assertOk();
        $this->webhook('checkout.session.completed', $session)->assertOk();             // duplicate delivery
        $this->webhook('checkout.session.completed', $session, 'evt_2')->assertOk();    // same payment, new event

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame('pi_1', $order->stripe_payment_intent_id);
        $this->assertSame(2, StripeEvent::query()->count());
        $this->assertNotNull(StripeEvent::query()->first()?->processed_at);

        $invoice = Invoice::query()->sole();
        $this->assertSame(InvoiceType::TaxInvoice, $invoice->type);
        $this->assertSame('SOL-000001', $invoice->number);
        $this->assertSame('SoldSolo Pty Ltd', $invoice->issuer_name);
        $this->assertSame('12 345 678 901', $invoice->issuer_abn);
        $this->assertSame(139400, $invoice->total_cents);
        $this->assertSame(12673, $invoice->gst_cents);
        $this->assertCount(2, $invoice->lines);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
        Notification::assertSentTo(new AnonymousNotifiable, InvoiceIssued::class, fn (InvoiceIssued $n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'kate@example.test');

        $this->assertSame('SOL-000002', app(InvoiceIssuer::class)->forOrder(tap($this->order(), fn ($o) => $o->forceFill(['status' => 'paid'])->save()))->number);
    }

    public function test_tax_invoice_pdf_has_what_the_ato_requires(): void
    {
        Notification::fake();
        $order = $this->order([['Assisted package', 299500]], ['buyer_abn' => '98 765 432 109']);
        app(Payments::class)->markPaid($order, 'pi_1', 'card');
        $pdf = app(InvoicePdf::class)->render(Invoice::query()->sole());

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        foreach (['Tax invoice', 'SoldSolo Pty Ltd', 'ABN 12 345 678 901', 'Kate Seller', 'ABN 98 765 432 109', 'Assisted package', '$2,995.00', 'GST included', '$272.27'] as $needle) {
            $this->assertStringContainsString($needle, $pdf);
        }
    }

    public function test_agencies_not_registered_for_gst_issue_plain_invoices_in_their_own_sequence(): void
    {
        Notification::fake();
        $agency = Agency::factory()->create(['name' => 'Northbank Property', 'legal_name' => 'Northbank Pty Ltd', 'abn' => '11 222 333 444']);
        $order = $this->order([['DIY package', 49900]], [], $agency);

        app(Payments::class)->markPaid($order, 'pi_9', 'card');

        $invoice = Invoice::query()->sole();
        $this->assertSame(InvoiceType::Invoice, $invoice->type);
        $this->assertSame('A'.$agency->id.'-000001', $invoice->number);
        $this->assertSame('Northbank Pty Ltd', $invoice->issuer_name);
        $this->assertSame(0, $invoice->gst_cents);
        $this->assertStringContainsString('not registered for GST', app(InvoicePdf::class)->render($invoice));
    }

    public function test_discounts_appear_on_the_invoice(): void
    {
        Notification::fake();
        $order = $this->order([['Plus package', 129500]], ['discount_cents' => 10000]);
        app(Payments::class)->markPaid($order, 'pi_1', 'card');

        $invoice = Invoice::query()->sole();
        $this->assertSame(119500, $invoice->total_cents);
        $this->assertSame(-10000, $invoice->lines[1]['total_cents']);
    }

    public function test_refunds_go_through_stripe_and_issue_an_adjustment_note(): void
    {
        Notification::fake();
        Http::fake(['api.stripe.com/v1/refunds' => Http::sequence()->push(['id' => 're_1', 'status' => 'succeeded'])->push(['id' => 're_2', 'status' => 'succeeded'])]);
        $agency = Agency::factory()->create();
        $order = $this->order([['Plus package', 129500]], ['stripe_account' => 'acct_agency'], $agency);
        app(Payments::class)->markPaid($order, 'pi_1', 'card');
        $admin = User::factory()->superAdmin()->create();

        app(Payments::class)->refund($order->refresh(), 50000, 'Changed package', $admin);

        $order->refresh();
        $this->assertSame(OrderStatus::PartlyRefunded, $order->status);
        $this->assertSame(50000, $order->refunded_cents);
        $note = Invoice::query()->where('type', InvoiceType::CreditNote)->sole();
        $this->assertSame(50000, $note->total_cents);
        $this->assertSame('Changed package', $note->reason);
        $this->assertNotNull($note->original_invoice_id);
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Stripe-Account', 'acct_agency') && $r['amount'] === 50000 && $r['payment_intent'] === 'pi_1');

        app(Payments::class)->refund($order, null, 'Cancelled', $admin);
        $this->assertSame(OrderStatus::Refunded, $order->refresh()->status);

        $this->expectException(\InvalidArgumentException::class);
        app(Payments::class)->refund($order, 1, 'Again', $admin);
    }

    public function test_refunds_made_in_stripe_are_picked_up_from_webhooks(): void
    {
        Notification::fake();
        $order = $this->order();
        app(Payments::class)->markPaid($order, 'pi_1', 'card');

        $this->webhook('charge.refunded', ['payment_intent' => 'pi_1', 'refunds' => ['data' => [['id' => 're_x', 'amount' => 129500, 'status' => 'succeeded']]]])->assertOk();

        $this->assertSame(OrderStatus::Refunded, $order->refresh()->status);
        $this->assertSame('Refunded in Stripe', Refund::query()->sole()->reason);
        $this->assertSame(1, Invoice::query()->where('type', InvoiceType::CreditNote)->count());
    }

    public function test_webhooks_with_bad_signatures_are_rejected(): void
    {
        $this->call('POST', 'http://localhost/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't=1,v1=bad', 'CONTENT_TYPE' => 'application/json'], '{"id":"evt","type":"x"}')
            ->assertStatus(400);
        $this->assertSame(0, StripeEvent::query()->count());
    }

    public function test_failed_events_keep_their_error_and_succeed_on_retry(): void
    {
        Notification::fake();
        $order = $this->order();
        $this->app->bind(InvoiceIssuer::class, fn () => new class extends InvoiceIssuer
        {
            public function forOrder(Order $order): Invoice
            {
                throw new \RuntimeException('Mail server down');
            }
        });

        try {
            $this->webhook('checkout.session.completed', ['mode' => 'payment', 'payment_status' => 'paid', 'client_reference_id' => $order->public_id, 'payment_intent' => 'pi_1']);
        } catch (\RuntimeException) {
            // The queued job rethrows so the queue retries it.
        }

        $event = StripeEvent::query()->sole();
        $this->assertSame(1, $event->attempts);
        $this->assertSame('Mail server down', $event->last_error);
        $this->assertNull($event->processed_at);

        $this->app->offsetUnset(InvoiceIssuer::class);
        (new ProcessStripeEvent($event->id))->handle(app(StripeEventRouter::class));

        $this->assertNotNull($event->refresh()->processed_at);
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_invoices_can_be_downloaded_by_the_buyer_agency_principal_and_staff_only(): void
    {
        Notification::fake();
        $agency = Agency::factory()->create();
        $order = $this->order([['DIY', 49900]], [], $agency);
        app(Payments::class)->markPaid($order, 'pi_1', 'card');
        $invoice = Invoice::query()->sole();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();

        $this->actingAs($order->user)->get('/invoices/'.$invoice->public_id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($principal)->get('/invoices/'.$invoice->public_id.'/pdf')->assertOk();
        $this->actingAs(User::factory()->superAdmin()->create())->get('/invoices/'.$invoice->public_id.'/pdf')->assertOk();
        $this->actingAs($agent)->get('/invoices/'.$invoice->public_id.'/pdf')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/invoices/'.$invoice->public_id.'/pdf')->assertNotFound();
    }
}
