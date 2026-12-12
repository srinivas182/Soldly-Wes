<?php

namespace App\Domain\Offer\Notifications;

use App\Domain\Inbox\InboxAccess;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Offers;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The seller or agent hears at once about a new, updated or withdrawn offer. Sealed offers stay sealed. */
class OfferReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Offer $offer, public readonly string $what = 'new') {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->offer->contact?->displayName() ?? 'A buyer';
        $address = $this->offer->listing?->displayAddress() ?? 'your listing';
        $subject = match ($this->what) {
            'updated' => "{$name} updated their offer on {$address}",
            'withdrawn' => "{$name} withdrew their offer on {$address}",
            'accepted' => "{$name} accepted your counter-offer on {$address}",
            'countered' => "{$name} countered on {$address}",
            'declined' => "{$name} declined your counter-offer on {$address}",
            default => "New offer on {$address} from {$name}",
        };
        $sealed = $this->offer->listing !== null ? Offers::sealedUntil($this->offer->listing) : null;
        $mail = (new MailMessage)->subject($subject)->line($subject.'.');
        if ($this->what !== 'withdrawn') {
            $mail->line($sealed !== null
                ? 'It is sealed until '.$sealed->copy()->setTimezone('Australia/Sydney')->format('j M, g:ia').'.'
                : app(Offers::class)->summary($this->offer));
        }
        if ($this->what === 'new') {
            foreach (LeadAssignment::replyByLines($this->offer->conversation_id, $notifiable) as $line) {
                $mail->line($line);
            }
        }
        $area = $notifiable instanceof User && $this->offer->conversation !== null ? InboxAccess::areaFor($notifiable, $this->offer->conversation) : 'seller';

        return $mail->action('See the offers', url("/{$area}/offers"))
            ->line('Nothing is binding until a contract is signed.');
    }
}
