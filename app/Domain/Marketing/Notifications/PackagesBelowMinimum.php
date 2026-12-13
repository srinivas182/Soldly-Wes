<?php

namespace App\Domain\Marketing\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * HQ raised the minimum price for packages that publish to the portals or socialrealestate.ai, and
 * some of the agency's packages are now below it (Sprint 30.2). Nothing is changed for them.
 */
class PackagesBelowMinimum extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $packages
     */
    public function __construct(public readonly array $packages, public readonly int $minimumCents) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $min = '$'.number_format($this->minimumCents / 100, $this->minimumCents % 100 === 0 ? 0 : 2);

        return (new MailMessage)
            ->subject('Some of your packages are below the new minimum price')
            ->line("Packages that publish to realestate.com.au, Domain or socialrealestate.ai now start at {$min}.")
            ->line('These packages are below that: '.implode(', ', $this->packages).'.')
            ->line('We have not changed them. Please raise their price, or make them website-only, before your next sale.')
            ->action('Review my packages', rtrim((string) config('app.url'), '/').'/agency/packages');
    }
}
