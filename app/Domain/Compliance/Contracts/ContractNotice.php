<?php

namespace App\Domain\Compliance\Contracts;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A plain update to the seller about their contract bundle (Sprint 17.1). */
class ContractNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $lines */
    public function __construct(public readonly ContractOrder $contract, public readonly string $subject, public readonly array $lines, public readonly string $button = 'See your contract') {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action($this->button, url('/seller/listings/'.$this->contract->listing?->public_id.'/contract'));
    }
}
