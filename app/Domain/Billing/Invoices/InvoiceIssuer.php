<?php

namespace App\Domain\Billing\Invoices;

use App\Domain\Billing\Enums\InvoiceType;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\OrderItem;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Notifications\InvoiceIssued;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Issues tax invoices for paid orders and adjustment notes for refunds, numbered in an unbroken
 * sequence per issuer, and emails them with the PDF attached.
 */
class InvoiceIssuer
{
    public function forOrder(Order $order): Invoice
    {
        $existing = Invoice::query()->where('order_id', $order->id)->where('type', '!=', InvoiceType::CreditNote)->first();
        if ($existing !== null) {
            return $existing;
        }

        $order->loadMissing(['items', 'agency']);
        $issuer = Issuer::for($order->issuerAgency());

        $lines = $order->items->map(fn (OrderItem $item) => [
            'description' => $item->description,
            'quantity' => $item->quantity,
            'unit_price_cents' => $item->unit_price_cents,
            'total_cents' => $item->total_cents,
            'gst_cents' => Gst::includedIn($item->total_cents, $issuer->gstRegistered),
        ])->values()->all();

        if ($order->discount_cents > 0) {
            $lines[] = [
                'description' => 'Discount',
                'quantity' => 1,
                'unit_price_cents' => -$order->discount_cents,
                'total_cents' => -$order->discount_cents,
                'gst_cents' => -Gst::includedIn($order->discount_cents, $issuer->gstRegistered),
            ];
        }

        $invoice = $this->issue($issuer, [
            'type' => $issuer->gstRegistered ? InvoiceType::TaxInvoice : InvoiceType::Invoice,
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'buyer_name' => $order->buyer_name,
            'buyer_email' => $order->buyer_email,
            'buyer_abn' => $order->buyer_abn,
            'lines' => $lines,
            'total_cents' => $order->total_cents,
            'gst_cents' => Gst::includedIn($order->total_cents, $issuer->gstRegistered),
        ]);

        Notification::route('mail', $order->buyer_email)->notify(new InvoiceIssued($invoice));

        return $invoice;
    }

    public function forRefund(Refund $refund): Invoice
    {
        $existing = Invoice::query()->where('refund_id', $refund->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $order = $refund->order;
        $original = $this->forOrder($order);
        $issuer = Issuer::for($order->issuerAgency());

        $invoice = $this->issue($issuer, [
            'type' => InvoiceType::CreditNote,
            'order_id' => $order->id,
            'refund_id' => $refund->id,
            'original_invoice_id' => $original->id,
            'user_id' => $order->user_id,
            'buyer_name' => $order->buyer_name,
            'buyer_email' => $order->buyer_email,
            'buyer_abn' => $order->buyer_abn,
            'lines' => [[
                'description' => "Refund for invoice {$original->number}",
                'quantity' => 1,
                'unit_price_cents' => $refund->amount_cents,
                'total_cents' => $refund->amount_cents,
                'gst_cents' => Gst::includedIn($refund->amount_cents, $issuer->gstRegistered),
            ]],
            'total_cents' => $refund->amount_cents,
            'gst_cents' => Gst::includedIn($refund->amount_cents, $issuer->gstRegistered),
            'reason' => $refund->reason,
        ]);

        Notification::route('mail', $order->buyer_email)->notify(new InvoiceIssued($invoice));

        return $invoice;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function issue(Issuer $issuer, array $attributes): Invoice
    {
        return DB::transaction(function () use ($issuer, $attributes): Invoice {
            DB::table('invoice_sequences')->insertOrIgnore(['issuer_key' => $issuer->key, 'next_number' => 1]);
            $sequence = DB::table('invoice_sequences')->where('issuer_key', $issuer->key)->lockForUpdate()->first();
            $number = (int) ($sequence->next_number ?? 1);
            DB::table('invoice_sequences')->where('issuer_key', $issuer->key)->update(['next_number' => $number + 1]);

            return Invoice::query()->create([
                ...$attributes,
                'issuer_key' => $issuer->key,
                'number' => $issuer->prefix().str_pad((string) $number, 6, '0', STR_PAD_LEFT),
                'agency_id' => $issuer->agencyId,
                'issuer_name' => $issuer->name,
                'issuer_abn' => $issuer->abn,
                'issuer_gst_registered' => $issuer->gstRegistered,
                'issuer_email' => $issuer->email,
                'issued_at' => now(),
            ]);
        });
    }
}
