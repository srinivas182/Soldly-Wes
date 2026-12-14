<?php

namespace App\Domain\Agency\Notifications;

use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\Gst;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The plan's prices are now "+ GST", from the next bill (Sprint 38.4). */
class PricesNowPlusGst extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{subtotal_cents: int, gst_cents: int, gst_percent: float, total_cents: int}  $quote
     */
    public function __construct(public readonly AgencySubscription $subscription, public readonly array $quote) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $period = $this->subscription->interval->value === 'year' ? 'year' : 'month';
        $next = $this->subscription->current_period_ends_at?->copy()->setTimezone('Australia/Sydney')->format('j F Y');
        $percent = rtrim(rtrim(number_format($this->quote['gst_percent'], 2), '0'), '.');

        return (new MailMessage)
            ->subject(Brand::name().' prices are now shown before GST')
            ->greeting('Hi,')
            ->line(Brand::name().' plan prices are now shown before GST, and GST is added when you pay.')
            ->line('From your next bill'.($next !== null ? " on {$next}" : '').', your '.$this->subscription->plan->name.' plan is:')
            ->line(Gst::dollars($this->quote['subtotal_cents'])." + GST of {$percent}% (".Gst::dollars($this->quote['gst_cents']).') = '.Gst::dollars($this->quote['total_cents'])." a {$period}.")
            ->line('Nothing is charged now. Your tax invoices show the GST on its own line.')
            ->action('See your billing', url('/agency/billing'))
            ->line('Questions? Reply to this email.');
    }
}
