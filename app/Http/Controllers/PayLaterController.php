<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Models\Order;
use App\Domain\Billing\PayLater\PayLater;
use App\Domain\Billing\PayLater\PayLaterPartner;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pay at settlement (Sprint 48.3): HQ connects partners for Soldly's own packages, each agency for
 * its storefront, and confirms or declines applications with the partner's reference.
 */
class PayLaterController extends Controller
{
    public function __construct(private readonly PayLater $payLater, private readonly AuditLogger $audit) {}

    public static function routes(string $area): void
    {
        Route::get('pay-later', [self::class, 'index'])->defaults('area', $area)->name('pay-later');
        Route::put('pay-later/partners/{partner}', [self::class, 'save'])->defaults('area', $area)->where('partner', 'property_credit|campaignagent')->name('pay-later.save');
        Route::post('pay-later/orders/{order}/approve', [self::class, 'approve'])->defaults('area', $area)->where('order', '[0-9A-Za-z]{10,40}')->name('pay-later.approve');
        Route::post('pay-later/orders/{order}/decline', [self::class, 'decline'])->defaults('area', $area)->where('order', '[0-9A-Za-z]{10,40}')->name('pay-later.decline');
    }

    public function index(Request $request): Response
    {
        $agency = $this->owner($request);
        $partners = PayLaterPartner::query()->where(fn ($q) => $agency === null ? $q->whereNull('agency_id') : $q->where('agency_id', $agency))->get()->keyBy('partner');
        $orders = $this->orders($agency)->whereNotNull('pay_later_partner')->with('listing')->latest('id')->limit(100)->get();

        return Inertia::render('pay-later', [
            'area' => (string) $request->route('area'),
            'partners' => collect(PayLater::PARTNERS)->map(fn (array $info, string $key) => [
                'partner' => $key, 'name' => $info['name'], 'website' => $info['website'],
                'enabled' => (bool) $partners->get($key)?->enabled, 'has_key' => $partners->get($key)?->integration_key !== null,
                'application_url' => $partners->get($key)->application_url ?? '', 'fee_note' => $partners->get($key)->fee_note ?? '', 'notify_email' => $partners->get($key)->notify_email ?? '',
            ])->values(),
            'orders' => $orders->map(fn (Order $o) => [
                'id' => $o->public_id, 'buyer' => $o->buyer_name, 'listing' => $o->listing?->displayAddress(), 'amount_cents' => $o->total_cents,
                'partner' => PayLater::PARTNERS[$o->pay_later_partner]['name'] ?? $o->pay_later_partner, 'status' => $o->pay_later_status, 'reference' => $o->pay_later_reference,
                'notified' => $o->pay_later_notified_at !== null, 'date' => $o->created_at->setTimezone('Australia/Sydney')->format('j M Y'),
            ])->values(),
        ]);
    }

    public function save(Request $request, string $partner): RedirectResponse
    {
        $agency = $this->owner($request);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'integration_key' => ['nullable', 'string', 'max:200'],
            'application_url' => ['required', 'url:https', 'max:500'],
            'fee_note' => ['required', 'string', 'min:5', 'max:255'],
            'notify_email' => ['required', 'email', 'max:190'],
        ], ['application_url.url' => 'Use the https link the partner gave you for vendors to apply.']);
        $model = PayLaterPartner::query()->firstOrNew(['agency_id' => $agency, 'partner' => $partner]);
        $model->fill([...$data, 'integration_key' => ($data['integration_key'] ?? '') !== '' ? $data['integration_key'] : $model->integration_key])->save();
        $this->audit->log('pay_later.partner_saved', $model, [], ['partner' => $partner, 'enabled' => (bool) $data['enabled']], $this->authUser($request));

        return back()->with('status', $data['enabled'] ? PayLater::PARTNERS[$partner]['name'].' is now offered at checkout.' : 'Saved. It is not offered at checkout.');
    }

    public function approve(Request $request, string $order): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:80']]);
        $this->payLater->approve($this->order($request, $order), (string) $data['reference'], $this->authUser($request));

        return back()->with('status', 'Approved. The order is paid by the partner and the listing carries on.');
    }

    public function decline(Request $request, string $order): RedirectResponse
    {
        $this->payLater->decline($this->order($request, $order), $this->authUser($request));

        return back()->with('status', 'Marked as declined. The vendor can still pay by card.');
    }

    /** HQ (null) or the current agency. */
    private function owner(Request $request): ?int
    {
        if ($request->route('area') === 'admin') {
            return null;
        }
        $id = app(CurrentAgency::class)->id();
        abort_if($id === null, 403);

        return $id;
    }

    /** @return Builder<Order> */
    private function orders(?int $agency): Builder
    {
        return Order::query()->when($agency === null, fn ($q) => $q->whereNull('agency_id'), fn ($q) => $q->where('agency_id', $agency));
    }

    private function order(Request $request, string $order): Order
    {
        return $this->orders($this->owner($request))->where('public_id', $order)->firstOrFail();
    }
}
