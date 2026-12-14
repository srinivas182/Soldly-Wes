<?php

namespace App\Domain\Billing\Partners;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The month's partner revenue statement, with its CSV attached (Sprint 35.8). */
class PartnerStatementReady extends Notification
{
    use Queueable;

    /** @param  array<string, mixed>  $statement */
    public function __construct(public readonly array $statement, public readonly string $csv) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->statement;
        $money = fn (int $cents) => ($cents < 0 ? '-$' : '$').number_format(abs($cents) / 100, 2);
        $period = (string) $s['period'];
        $mail = (new MailMessage)->subject(Brand::name()." partner statement for {$period}")
            ->line('Revenue (incl. GST): '.$money((int) $s['gross_cents']).'. Platform fees from agency sales: '.$money((int) $s['application_fees_cents']).'.')
            ->line('Refunds: '.$money((int) $s['refunds_cents']).'. GST: '.$money((int) $s['gst_cents']).'. Stripe fees: '.$money((int) $s['stripe_fees_cents']).'.')
            ->line('Amount to share: '.$money((int) $s['net_cents']).'.');
        foreach ((array) $s['partners'] as $p) {
            $mail->line($p['name'].' ('.$p['percent'].'%): '.$money((int) $p['cents']).'.');
        }
        $rec = (array) $s['reconciliation'];
        if ((bool) $rec['stripe_available'] && (int) $rec['difference_cents'] !== 0) {
            $mail->line('Stripe and '.Brand::name().' differ by '.$money((int) $rec['difference_cents']).' this month: worth a look before you rely on these figures.');
        }

        return $mail->line('The full statement is attached. Your accountant confirms the final figures.')
            ->attachData($this->csv, "soldsolo-partner-statement-{$period}.csv", ['mime' => 'text/csv']);
    }
}
