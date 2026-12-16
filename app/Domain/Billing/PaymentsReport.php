<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Sre\SrePayment;
use Illuminate\Support\Carbon;

/**
 * HQ's payments report for a month (Sprint 48.4): Soldly's own orders by how they were paid (card,
 * Afterpay, Property.Credit, CampaignAgent), money sent to SRE through Stripe, and what needs a look.
 */
class PaymentsReport
{
    public const METHODS = ['card' => 'Card', 'afterpay_clearpay' => 'Afterpay', 'property_credit' => 'Property.Credit (at settlement)', 'campaignagent' => 'CampaignAgent (at settlement)'];

    /**
     * @return array{period: string, methods: list<array{method: string, label: string, orders: int, cents: int}>, sre: array{paid_cents: int, paid: int, refunded_cents: int, waiting: int, cancelled: int}, attention: list<array{kind: string, text: string}>}
     */
    public function for(string $period): array
    {
        $from = Carbon::createFromFormat('Y-m-d', $period.'-01', 'Australia/Sydney')?->startOfMonth()->utc() ?? now()->startOfMonth();
        $to = $from->copy()->setTimezone('Australia/Sydney')->addMonth()->startOfMonth()->utc();
        $paid = Order::query()->whereNull('agency_id')->whereIn('status', [OrderStatus::Paid->value, OrderStatus::PartlyRefunded->value, OrderStatus::Refunded->value])
            ->where('paid_at', '>=', $from)->where('paid_at', '<', $to)->where('total_cents', '>', 0)->get(['payment_method', 'total_cents']);
        $methods = [];
        foreach ($paid->groupBy(fn (Order $o) => $o->payment_method ?? 'card') as $method => $group) {
            $methods[] = ['method' => (string) $method, 'label' => self::METHODS[$method] ?? (string) $method, 'orders' => $group->count(), 'cents' => (int) $group->sum('total_cents')];
        }
        usort($methods, fn ($a, $b) => $b['cents'] <=> $a['cents']);
        $sre = SrePayment::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->get();
        $attention = [];
        foreach (SrePayment::query()->with(['sreOrder', 'listing'])->whereIn('status', ['pending', 'needs_action', 'failed'])->orderBy('created_at')->get() as $p) {
            $attention[] = ['kind' => 'sre', 'text' => 'SRE package '.($p->sreOrder->name ?? '').' for '.($p->listing?->displayAddress() ?? 'a listing').' is waiting to be paid'.($p->last_error !== null ? ": {$p->last_error}" : '.')];
        }
        foreach (Order::query()->with('listing')->where('pay_later_status', 'awaiting')->where('created_at', '<', now()->subDays(3))->get() as $o) {
            $attention[] = ['kind' => 'pay_later', 'text' => "{$o->buyer_name}'s pay-at-settlement application for ".($o->listing?->displayAddress() ?? 'a listing').' has waited more than 3 days.'];
        }

        return [
            'period' => $period,
            'methods' => $methods,
            'sre' => [
                'paid_cents' => (int) $sre->whereIn('status', ['paid', 'refunded'])->sum('amount_cents'),
                'paid' => $sre->whereIn('status', ['paid', 'refunded'])->count(),
                'refunded_cents' => (int) $sre->where('status', 'refunded')->sum('amount_cents'),
                'waiting' => $sre->whereIn('status', ['pending', 'needs_action', 'failed'])->count(),
                'cancelled' => $sre->where('status', 'cancelled')->count(),
            ],
            'attention' => $attention,
        ];
    }
}
