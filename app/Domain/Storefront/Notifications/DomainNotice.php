<?php

namespace App\Domain\Storefront\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Own-domain news for principals (Sprint 12.4): the domain is live, or it has stopped working. */
class DomainNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $problems
     */
    public function __construct(public readonly string $what, public readonly string $host, public readonly array $problems = []) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->what === 'live') {
            return (new MailMessage)->subject("Your storefront is live at {$this->host}")
                ->line("Your storefront now opens at https://{$this->host}. Your old ".Brand::name().' address sends visitors there, and your listings, brochures and QR codes use it.')
                ->action('Open your storefront', "https://{$this->host}");
        }

        $mail = (new MailMessage)->subject("{$this->host} has stopped pointing to your storefront")
            ->line("Our daily check found that {$this->host} no longer reaches your storefront, so your links are using your ".Brand::name()." address until it's fixed.");
        foreach ($this->problems as $problem) {
            $mail->line($problem);
        }

        return $mail->line('Once the records are right again, your domain comes back by itself.')
            ->action('See the records to fix', url('/agency/storefront/domain'));
    }
}
