<?php

namespace App\Domain\Offer\Notifications;

use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Offers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The buyer's copy of their offer, or news about it, with their private link. */
class OfferSentToBuyer extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Offer $offer, public readonly string $what = 'sent', public readonly ?string $note = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->offer->listing?->displayAddress() ?? 'the property';
        $subject = match ($this->what) {
            'countered' => "The seller countered your offer on {$address}",
            'accepted' => "Your offer on {$address} was accepted",
            'declined' => "Your offer on {$address} was declined",
            'best_and_final' => "Best and final offers for {$address}",
            'lapsed' => "Update on {$address}",
            'new_offer' => "Another offer was made on {$address}",
            'verify_needed' => "Verify your ID to send your offer on {$address}",
            default => "Your offer on {$address}",
        };
        $mail = (new MailMessage)->subject($subject);
        $mail->line($this->what === 'sent' ? 'Your offer has been sent to the seller: '.app(Offers::class)->summary($this->offer).'.' : $subject.'.');
        if ($this->note !== null) {
            $mail->line($this->note);
        }

        return $mail->action('See your offer', Offers::link($this->offer))
            ->line('Keep this email: the link lets you update or withdraw your offer. Nothing is binding until a contract is signed.');
    }
}
