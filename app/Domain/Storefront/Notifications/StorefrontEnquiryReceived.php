<?php

namespace App\Domain\Storefront\Notifications;

use App\Domain\Enquiry\Models\Enquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A message from the storefront's contact page. Replying goes straight to the sender. */
class StorefrontEnquiryReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Enquiry $enquiry, public readonly string $storefront) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $e = $this->enquiry;
        $mail = (new MailMessage)
            ->subject("New message from your storefront: {$e->name}")
            ->replyTo((string) $e->email, (string) $e->name)
            ->line("{$e->name} sent a message through {$this->storefront}.")
            ->line('Email: '.$e->email);
        if ($e->phone !== null) {
            $mail->line('Phone: '.$e->phone);
        }

        return $mail->line('Message: '.$e->message)->line('Reply to this email to answer them.');
    }
}
