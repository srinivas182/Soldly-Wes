<?php

namespace App\Domain\Inspection\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VendorReportShared extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $address, public readonly string $url, public readonly string $from) {}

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
            ->subject("Buyer interest in {$this->address}")
            ->line("{$this->from} has shared the latest report on buyer interest in {$this->address}: enquiries, inspections and what buyers thought.")
            ->action('See the report', $this->url)
            ->line('The link works for 30 days.');
    }
}
