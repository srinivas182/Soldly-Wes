<?php

namespace App\Domain\Esign\Notifications;

use App\Domain\Esign\Models\Envelope;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An envelope was signed by everyone (with the link to the signed copy), declined, or cancelled.
 * For a WA Offer and Acceptance, the completed email to the buyer is how acceptance is communicated.
 */
class EnvelopeFinished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Envelope $envelope, public readonly string $what, public readonly ?string $link = null, public readonly ?string $note = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->envelope->listing->displayAddress();
        $title = $this->envelope->title;
        $mail = (new MailMessage)->subject(match ($this->what) {
            'completed' => "Signed: {$title} for {$address}",
            'declined' => "Not signed: {$title} for {$address}",
            default => "Cancelled: {$title} for {$address}",
        });
        $mail->line(match ($this->what) {
            'completed' => "Everyone has signed {$title} for {$address}. Keep the signed copy: it includes a signing certificate and a digital seal that shows if anything changes.",
            'declined' => "{$title} for {$address} was declined, so it was not signed.",
            default => "{$title} for {$address} was cancelled. You don't need to do anything.",
        });
        if ($this->envelope->kind === 'offer_acceptance' && $this->what === 'completed') {
            $mail->line('The seller has signed the Offer and Acceptance. This email tells you the offer has been accepted.');
        }
        if ($this->note !== null) {
            $mail->line($this->note);
        }

        return $this->link !== null ? $mail->action($this->what === 'completed' ? 'Download the signed copy' : 'See details', $this->link) : $mail;
    }
}
