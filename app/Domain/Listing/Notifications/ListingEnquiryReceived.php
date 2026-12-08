<?php

namespace App\Domain\Listing\Notifications;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A buyer enquired from the listing page. Replying to the email goes straight to the buyer. */
class ListingEnquiryReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Enquiry $enquiry, public readonly Listing $listing) {}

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
        $address = $this->listing->displayAddress();
        $home = $notifiable instanceof User && $this->listing->seller_id === $notifiable->id ? '/seller' : '/agency';

        $mail = (new MailMessage)
            ->subject("New enquiry about {$address}")
            ->replyTo((string) $e->email, (string) $e->name)
            ->line("{$e->name} has asked about {$address}.")
            ->line('Email: '.$e->email);

        if ($e->phone !== null) {
            $mail->line('Phone: '.$e->phone);
        }
        if (($e->meta['documents'] ?? false) === true) {
            $mail->line('They would like the contract or disclosure documents.');
        }
        if ($e->message !== null && $e->message !== '') {
            $mail->line('Message: '.$e->message);
        }

        return $mail
            ->line('Reply to this email to answer them. Buyers who hear back within the hour are far more likely to inspect.')
            ->action('See all enquiries', rtrim((string) config('app.url'), '/').$home);
    }
}
