<?php

namespace App\Domain\Crm\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The agency's CRM has been failing for an hour (Sprint 14.1). Sent once per problem. */
class CrmFailing extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $crm, public readonly string $reason) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(''.Brand::name()." and {$this->crm} aren't syncing")
            ->line('For the last hour, '.Brand::name()." couldn't sync with {$this->crm}. The latest reason: {$this->reason}")
            ->line('Nothing is lost: changes wait and go through once it works again. '.Brand::name().' keeps trying by itself.')
            ->action('See what to fix', url('/agency/crm'));
    }
}
