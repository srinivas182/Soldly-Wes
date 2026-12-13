<?php

namespace App\Domain\Api\V2\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The monthly reminder that a partner still calls API v1, and what to change (Sprint 13.2). */
class ApiV1Retiring extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $partner, public readonly int $calls, public readonly string $sunset, public readonly bool $forAgency) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->partner} still uses ".Brand::name()." API v1, which ends on {$this->sunset}")
            ->line($this->forAgency
                ? "Your partner {$this->partner} made ".number_format($this->calls).' calls to '.Brand::name()."'s Listings API v1 in the last 30 days. v1 stops working on {$this->sunset}."
                : "{$this->partner} made ".number_format($this->calls).' calls to '.Brand::name()."'s Listings API v1 in the last 30 days. v1 stops working on {$this->sunset}.")
            ->line($this->forAgency
                ? 'Please pass this on to whoever looks after the partner’s website or app. Moving to v2 takes most developers an hour or two.'
                : 'Change /api/v1 to /api/v2 in your calls. Errors are now problem details, listings gain inspections, agents and portals, and webhooks carry v2 payloads.')
            ->action('What changed in v2', 'https://'.config('soldly.domains.developers').'/docs/changelog');
    }
}
