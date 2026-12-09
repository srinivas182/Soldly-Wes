<?php

namespace App\Domain\Esign\Notifications;

use App\Domain\Esign\Models\EnvelopeSigner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Asks a signer to sign (or reminds them). */
class SignRequest extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly EnvelopeSigner $signer, public readonly bool $reminder = false) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $envelope = $this->signer->envelope;
        $address = $envelope->listing->displayAddress();

        return (new MailMessage)->subject(($this->reminder ? 'Reminder: ' : '')."Please sign: {$envelope->title} for {$address}")
            ->greeting('Hello '.$this->signer->name.',')
            ->line("You have been asked to sign {$envelope->title} for {$address}, as the ".strtolower($this->signer->roleLabel()).'.')
            ->line('We will text a code to your mobile, then show you the document to read before you sign.')
            ->action('Read and sign', $this->signer->url())
            ->line('Have your conveyancer or solicitor check the document before you sign. If you don\'t want to sign, you can decline on the same page.');
    }
}
