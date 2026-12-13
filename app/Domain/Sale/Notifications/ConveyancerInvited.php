<?php

namespace App\Domain\Sale\Notifications;

use App\Domain\Sale\Models\SaleParty;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A conveyancer's private link to a sale (or to prepare the contract before listing). */
class ConveyancerInvited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SaleParty $party, public readonly string $from) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->party->listing->displayAddress();
        $side = $this->party->side === 'seller' ? 'the seller' : 'the buyer';
        $mail = (new MailMessage)->subject("Sale of {$address}: you have been added as {$side}'s conveyancer")
            ->greeting('Hello '.$this->party->name.',')
            ->line("{$this->from} has added you as {$side}'s conveyancer or solicitor for {$address} on ".Brand::name().'.');
        if ($this->party->sale_id === null) {
            $mail->line('They would like you to prepare the contract and disclosure documents before the property is advertised. The link shows what their state checklist still needs, and you can upload straight to their vault.');
        } else {
            $mail->line('The link shows the agreed terms (sale advice), the documents, and the steps to settlement, which you can update.');
        }
        if (filled($this->party->request_note)) {
            $mail->line('Their note: '.$this->party->request_note);
        }

        return $mail->action('Open the sale', $this->party->url())
            ->line('No account is needed. We will email you a code to open it. '.Brand::name().' never asks for bank details: confirm any payment instructions by phone.');
    }
}
