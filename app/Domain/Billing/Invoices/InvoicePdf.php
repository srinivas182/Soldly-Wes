<?php

namespace App\Domain\Billing\Invoices;

use App\Domain\Billing\Enums\InvoiceType;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Models\Invoice;

/**
 * Lays out a tax invoice or adjustment note with everything the ATO asks for: the words "Tax
 * invoice", the issuer's name and ABN, the date, what was sold, the GST, and the buyer's name
 * (needed for sales of $1,000 or more; always shown).
 */
class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $pdf = new SimplePdf;
        $y = 60;

        $pdf->text(50, $y, $invoice->type->title(), 22, true);
        $pdf->textRight(545, $y, $invoice->number, 12, true);
        $y += 34;

        $pdf->text(50, $y, $invoice->issuer_name, 11, true);
        $pdf->textRight(545, $y, 'Date: '.$invoice->issued_at->timezone('Australia/Sydney')->format('j F Y'), 10);
        $y += 15;
        if ($invoice->issuer_abn !== null) {
            $pdf->text(50, $y, 'ABN '.$invoice->issuer_abn, 10);
            $y += 15;
        }
        if ($invoice->issuer_email !== null) {
            $pdf->text(50, $y, $invoice->issuer_email, 10);
            $y += 15;
        }

        $y += 15;
        $pdf->text(50, $y, 'Bill to', 9, true);
        $y += 14;
        $pdf->text(50, $y, $invoice->buyer_name, 10);
        $y += 14;
        $pdf->text(50, $y, $invoice->buyer_email, 10);
        if ($invoice->buyer_abn !== null) {
            $y += 14;
            $pdf->text(50, $y, 'ABN '.$invoice->buyer_abn, 10);
        }

        if ($invoice->type === InvoiceType::CreditNote && $invoice->original !== null) {
            $y += 22;
            $pdf->text(50, $y, 'Adjusts tax invoice '.$invoice->original->number.($invoice->reason ? '. Reason: '.$invoice->reason : ''), 10);
        }

        $y += 34;
        $pdf->text(50, $y, 'Description', 9, true);
        $pdf->textRight(400, $y, 'Qty', 9, true);
        $pdf->textRight(470, $y, 'GST', 9, true);
        $pdf->textRight(545, $y, 'Amount', 9, true);
        $y += 6;
        $pdf->line(50, $y, 545, $y);

        foreach ($invoice->lines as $line) {
            $y += 18;
            $pdf->text(50, $y, mb_strimwidth($line['description'], 0, 60, '...'), 10);
            $pdf->textRight(400, $y, (string) $line['quantity'], 10);
            $pdf->textRight(470, $y, Gst::dollars($line['gst_cents']), 10);
            $pdf->textRight(545, $y, Gst::dollars($line['total_cents']), 10);
        }

        $y += 10;
        $pdf->line(300, $y, 545, $y);
        $y += 18;
        $label = $invoice->type === InvoiceType::CreditNote ? 'Total refunded' : 'Total';
        $pdf->text(300, $y, $label.($invoice->issuer_gst_registered ? ' (includes GST)' : ''), 11, true);
        $pdf->textRight(545, $y, Gst::dollars($invoice->total_cents), 11, true);
        $y += 16;
        if ($invoice->issuer_gst_registered) {
            $pdf->text(300, $y, 'GST included', 10);
            $pdf->textRight(545, $y, Gst::dollars($invoice->gst_cents), 10);
        } else {
            $pdf->text(300, $y, 'No GST: the seller is not registered for GST.', 9);
        }

        $y += 50;
        $pdf->text(50, $y, 'Prices are in Australian dollars. Keep this document for your records.', 9);

        return $pdf->output();
    }
}
