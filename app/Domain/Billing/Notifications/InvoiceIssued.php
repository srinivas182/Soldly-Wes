<?php

namespace App\Domain\Billing\Notifications;

use App\Domain\Billing\Enums\InvoiceType;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Invoices\InvoicePdf;
use App\Domain\Billing\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails the buyer their tax invoice (or adjustment note) with the PDF attached.
 */
class InvoiceIssued extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Invoice $invoice) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $i = $this->invoice;
        $refund = $i->type === InvoiceType::CreditNote;

        $mail = (new MailMessage)
            ->subject(($refund ? 'Refund' : 'Receipt').' from '.$i->issuer_name.' ('.$i->number.')')
            ->line($refund
                ? 'We have refunded '.Gst::dollars($i->total_cents).'. Your adjustment note is attached.'
                : 'Thank you for your payment of '.Gst::dollars($i->total_cents).'. Your '.strtolower($i->type->title()).' is attached.');

        if ($refund) {
            $mail->line('Refunds usually reach your account within 5 to 10 business days.');
        }

        return $mail->attachData(app(InvoicePdf::class)->render($i), $i->fileName(), ['mime' => 'application/pdf']);
    }
}
