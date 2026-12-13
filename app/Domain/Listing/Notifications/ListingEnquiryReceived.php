<?php

namespace App\Domain\Listing\Notifications;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A buyer enquired from the listing page. Replying to the email goes straight to the buyer. */
class ListingEnquiryReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Enquiry $enquiry, public readonly Listing $listing, public readonly ?Conversation $conversation = null) {}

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
        $reply = $this->conversation?->replyAddress();

        $mail = (new MailMessage)
            ->subject("New enquiry about {$address}")
            ->replyTo($reply ?? (string) $e->email, $reply !== null ? null : (string) $e->name)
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

        foreach (LeadAssignment::replyByLines($this->conversation?->id, $notifiable) as $line) {
            $mail->line($line);
        }

        $url = $notifiable instanceof User && $this->conversation !== null
            ? InboxAccess::url($notifiable, $this->conversation)
            : rtrim((string) config('app.url'), '/').($notifiable instanceof User && $this->listing->seller_id === $notifiable->id ? '/seller/inbox' : '/agency/inbox');

        return $mail
            ->line('Reply to this email to answer them'.($reply !== null ? ' through '.Brand::name().'; your own email address is not shown' : '').'. Buyers who hear back within the hour are far more likely to inspect.')
            ->action('Open the conversation', $url);
    }
}
