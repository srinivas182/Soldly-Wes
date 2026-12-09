<?php

namespace App\Domain\Vault\Notifications;

use App\Domain\Vault\Models\DisclosureLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A buyer's private link to the contract and disclosure documents shared with them. */
class DocumentsShared extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $titles  what was just given (empty when the link is sent again)
     */
    public function __construct(public readonly DisclosureLink $link, public readonly array $titles = []) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->link->listing->displayAddress();
        $mail = (new MailMessage)->subject("Documents for {$address}")->greeting('Hello '.$this->link->name.',');
        $mail->line($this->titles === []
            ? "Here is your private link to the documents for {$address}."
            : "The seller has shared documents for {$address} with you: ".implode(', ', $this->titles).'.');

        return $mail->action('See the documents', $this->link->url())
            ->line('We will text a code to your mobile to open them. Please confirm you have received them on that page.')
            ->line('Have your conveyancer or solicitor check the documents before you sign anything.');
    }
}
