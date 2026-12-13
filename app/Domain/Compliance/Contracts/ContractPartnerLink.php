<?php

namespace App\Domain\Compliance\Contracts;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The partner conveyancer's private link to a contract job (Sprint 17.1). */
class ContractPartnerLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ContractOrder $contract, public readonly string $url, public readonly bool $again = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->contract->listing?->displayAddress() ?? 'a property';
        $due = $this->contract->due_at?->copy()->setTimezone('Australia/Sydney')->format('l j F');

        return (new MailMessage)->subject(($this->again ? 'Updated: ' : 'New contract job: ').$address.' ('.$this->contract->state.')')
            ->greeting('Hello '.$this->contract->partner_name.',')
            ->line(($this->again ? 'The details for this contract job have changed, or a new link was asked for. ' : 'A '.Brand::name().' seller has ordered a contract of sale bundle. ')
                ."The property is {$address}.")
            ->line($due !== null ? "It is due by {$due}." : 'Please start as soon as you can.')
            ->action('Open the job', $this->url)
            ->line('We will email a code to this address when you open it. Earlier links for this job no longer work.');
    }
}
