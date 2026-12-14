<?php

namespace App\Domain\Site\Requests;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Invoices\Issuer;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Payments;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Site\Requests\Notifications\WebsiteRequestUpdate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Paid website change requests (Sprint 30.4).
 *
 * requested → quoted → paid → in_progress → done. HQ can decline before payment; the agency can
 * cancel before payment. Work starts only once paid. A finished change can be offered to every
 * agency as an add-on; buying one opens an already-quoted request at the add-on's price.
 */
class WebsiteRequests
{
    public function __construct(private readonly Payments $payments, private readonly AuditLogger $audit) {}

    /**
     * @param  array{title: string, details: string, page?: string|null, urgent?: bool}  $data
     */
    public function submit(Agency $agency, User $by, array $data, ?UploadedFile $screenshot = null): WebsiteChangeRequest
    {
        $request = WebsiteChangeRequest::query()->create([
            'agency_id' => $agency->id,
            'requested_by' => $by->id,
            'title' => $data['title'],
            'details' => $data['details'],
            'page' => $data['page'] ?? null,
            'urgent' => (bool) ($data['urgent'] ?? false),
            'screenshot_path' => $screenshot?->store("website-requests/{$agency->id}", 'public'),
            'status' => 'requested',
        ]);
        $this->audit->log('website_request.submitted', $request, [], ['title' => $request->title], $by);
        $this->toHq($request, 'received');

        return $request;
    }

    /**
     * @throws ValidationException
     */
    public function quote(WebsiteChangeRequest $request, int $cents, ?int $days, ?string $note, User $by): WebsiteChangeRequest
    {
        $this->assertStatus($request, ['requested', 'quoted'], 'This request has already been paid for.');
        $request->forceFill(['status' => 'quoted', 'quote_cents' => $cents, 'quote_days' => $days, 'quote_note' => $note, 'quoted_at' => now()])->save();
        $this->audit->log('website_request.quoted', $request, [], ['cents' => $cents, 'days' => $days], $by);
        Notification::send($request->agency->principals(), new WebsiteRequestUpdate($request, 'quoted'));

        return $request;
    }

    /**
     * Approve the quote and pay: returns where to send the agency (Stripe, or back when free).
     *
     * @throws ValidationException
     */
    public function pay(WebsiteChangeRequest $request, User $by, string $successUrl, string $cancelUrl): string
    {
        $order = DB::transaction(function () use ($request, $by): Order {
            $fresh = WebsiteChangeRequest::query()->lockForUpdate()->findOrFail($request->id);
            $this->assertStatus($fresh, ['quoted'], 'There is no quote to pay for.');
            $agency = $fresh->agency;
            $cents = Gst::add((int) $fresh->quote_cents); // HQ quotes before GST (Sprint 38.6)
            if ($fresh->order_id !== null && ($old = Order::query()->find($fresh->order_id)) !== null && $old->total_cents === $cents && ! $old->status->isSettled()) {
                return $old; // a second click reuses the unpaid order
            }
            $issuer = Issuer::for(null);
            $order = Order::query()->create([
                'kind' => OrderKind::WebsiteWork,
                'agency_id' => $agency->id,
                'user_id' => $by->id,
                'buyer_name' => $agency->legal_name ?? $agency->name,
                'buyer_email' => $agency->email ?? $by->email,
                'buyer_abn' => $agency->abn,
                'subtotal_cents' => $cents,
                'discount_cents' => 0,
                'member_discount_cents' => 0,
                'total_cents' => $cents,
                'gst_cents' => Gst::includedIn($cents, $issuer->gstRegistered),
                'stripe_account' => null,
            ]);
            $order->items()->create([
                'description' => 'Website: '.Str::limit($fresh->title, 150),
                'quantity' => 1,
                'unit_price_cents' => $cents,
                'total_cents' => $cents,
                'is_addon' => false,
            ]);
            $fresh->forceFill(['order_id' => $order->id])->save();

            return $order;
        });

        return $this->payments->checkout($order, $successUrl, $cancelUrl);
    }

    /** Buy an add-on: an already-quoted request at its price, then the usual payment. */
    public function buyAddon(Agency $agency, WebsiteAddon $addon, User $by, string $successUrl, string $cancelUrl): string
    {
        if (! $addon->active) {
            throw ValidationException::withMessages(['addon' => 'This add-on is no longer offered.']);
        }
        $open = WebsiteChangeRequest::query()->where('agency_id', $agency->id)->where('website_addon_id', $addon->id)
            ->whereIn('status', ['quoted', 'paid', 'in_progress', 'done'])->first();
        if ($open !== null && $open->status !== 'quoted') {
            throw ValidationException::withMessages(['addon' => "You already have {$addon->name}."]);
        }

        $request = $open ?? WebsiteChangeRequest::query()->create([
            'agency_id' => $agency->id,
            'requested_by' => $by->id,
            'title' => "Add-on: {$addon->name}",
            'details' => $addon->summary,
            'status' => 'quoted',
            'website_addon_id' => $addon->id,
        ]);
        $request->forceFill(['quote_cents' => $addon->price_cents, 'quoted_at' => $request->quoted_at ?? now()])->save();

        return $this->pay($request, $by, $successUrl, $cancelUrl);
    }

    /** The order was paid (OrderPaid listener): into HQ's queue. */
    public function paid(Order $order): void
    {
        if ($order->kind !== OrderKind::WebsiteWork) {
            return;
        }
        $request = WebsiteChangeRequest::query()->where('order_id', $order->id)->where('status', 'quoted')->first();
        if ($request === null) {
            return;
        }
        $request->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        $this->audit->log('website_request.paid', $request, [], ['order' => $order->public_id]);
        $this->toHq($request, 'paid');
    }

    /** A full refund before the work is done cancels the request (OrderRefunded listener). */
    public function refunded(Refund $refund): void
    {
        $order = $refund->order;
        if ($order->kind !== OrderKind::WebsiteWork || $order->refundableCents() > 0) {
            return;
        }
        WebsiteChangeRequest::query()->where('order_id', $order->id)->whereIn('status', ['paid', 'in_progress'])->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    public function start(WebsiteChangeRequest $request, User $by): void
    {
        $this->assertStatus($request, ['paid'], 'Only paid requests can be started.');
        $request->forceFill(['status' => 'in_progress', 'started_at' => now()])->save();
        $this->audit->log('website_request.started', $request, [], [], $by);
    }

    public function finish(WebsiteChangeRequest $request, ?string $note, User $by): void
    {
        $this->assertStatus($request, ['paid', 'in_progress'], 'Only paid requests can be finished.');
        $request->forceFill(['status' => 'done', 'done_at' => now(), 'done_note' => $note, 'started_at' => $request->started_at ?? now()])->save();
        $this->audit->log('website_request.done', $request, [], [], $by);
        Notification::send($request->agency->principals(), new WebsiteRequestUpdate($request, 'done'));
    }

    public function decline(WebsiteChangeRequest $request, string $reason, User $by): void
    {
        $this->assertStatus($request, ['requested', 'quoted'], 'A paid request can only be refunded from Billing.');
        $request->forceFill(['status' => 'declined', 'quote_note' => $reason])->save();
        $this->audit->log('website_request.declined', $request, [], [], $by);
        Notification::send($request->agency->principals(), new WebsiteRequestUpdate($request, 'declined'));
    }

    public function cancel(WebsiteChangeRequest $request, User $by): void
    {
        $this->assertStatus($request, ['requested', 'quoted'], 'A paid request can no longer be cancelled here. Please contact us.');
        $request->forceFill(['status' => 'cancelled'])->save();
        $this->audit->log('website_request.cancelled', $request, [], [], $by);
    }

    /** Offer a finished change to every agency as an add-on. */
    public function offerAsAddon(WebsiteChangeRequest $request, string $name, string $summary, int $cents, User $by): WebsiteAddon
    {
        $this->assertStatus($request, ['done'], 'Finish the change before offering it to others.');
        $base = Str::limit(Str::slug($name), 50, '') ?: 'addon';
        $slug = $base;
        for ($n = 2; WebsiteAddon::query()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }
        $addon = WebsiteAddon::query()->create(['slug' => $slug, 'name' => $name, 'summary' => $summary, 'price_cents' => $cents, 'made_from_request_id' => $request->id]);
        if ($request->website_addon_id === null) {
            $request->forceFill(['website_addon_id' => $addon->id])->save();
        }
        $this->audit->log('website_addon.created', $addon, [], ['from' => $request->public_id], $by);

        return $addon;
    }

    /**
     * @param  list<string>  $allowed
     *
     * @throws ValidationException
     */
    private function assertStatus(WebsiteChangeRequest $request, array $allowed, string $message): void
    {
        if (! in_array($request->status, $allowed, true)) {
            throw ValidationException::withMessages(['request' => $message]);
        }
    }

    private function toHq(WebsiteChangeRequest $request, string $event): void
    {
        $to = (string) config('soldly.contact.enquiries_email');
        if ($to !== '') {
            Notification::route('mail', $to)->notify(new WebsiteRequestUpdate($request, $event));
        }
    }
}
