<?php

namespace App\Domain\Site\Requests\Notifications;

use App\Domain\Site\Requests\WebsiteChangeRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Each step of a website change request (Sprint 30.4). To HQ: received, paid. To the agency:
 * quoted, done, declined.
 */
class WebsiteRequestUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $event  received, paid, quoted, done or declined
     */
    public function __construct(public readonly WebsiteChangeRequest $request, public readonly string $event) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->request->loadMissing('agency');
        $base = rtrim((string) config('app.url'), '/');
        $agencyUrl = $base.'/agency/website/requests';
        $adminUrl = $base.'/admin/website-requests';
        $price = $r->quote_cents !== null ? '$'.number_format($r->quote_cents / 100, 2) : '';

        return match ($this->event) {
            'received' => (new MailMessage)
                ->subject(($r->urgent ? 'Urgent: ' : '')."Website change request from {$r->agency->name}")
                ->line("{$r->agency->name} asked for: {$r->title}")
                ->line($r->details)
                ->action('Quote it', $adminUrl),
            'paid' => (new MailMessage)
                ->subject("Paid: {$r->title} for {$r->agency->name}")
                ->line("{$r->agency->name} paid {$price} for \"{$r->title}\". It's ready to start.")
                ->action('Open the request', $adminUrl),
            'quoted' => (new MailMessage)
                ->subject("Your quote: {$r->title}")
                ->line("We can do \"{$r->title}\" for {$price} (including GST)".($r->quote_days !== null ? ", in about {$r->quote_days} working days after you pay." : '.'))
                ->line($r->quote_note ?? '')
                ->line('Approve and pay to put it in our queue. Nothing happens until you do.')
                ->action('Approve and pay', $agencyUrl),
            'done' => (new MailMessage)
                ->subject("Done: {$r->title}")
                ->line("Your website change \"{$r->title}\" is finished.")
                ->line($r->done_note ?? '')
                ->action('See your requests', $agencyUrl),
            default => (new MailMessage)
                ->subject("We can't do: {$r->title}")
                ->line("We're sorry, we can't do \"{$r->title}\".")
                ->line($r->quote_note ?? '')
                ->action('See your requests', $agencyUrl),
        };
    }
}
