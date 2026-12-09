<?php

namespace App\Domain\Proposals\Notifications;

use App\Domain\Brand\BrandedMail;
use App\Domain\Proposals\Models\Proposal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The owner's link to their proposal. */
class ProposalForOwner extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Proposal $proposal) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->proposal->loadMissing(['agency', 'agent', 'deal']);

        return BrandedMail::for($p->agency, $p->deal->office_id)->subject("Your proposal from {$p->agency->name}: {$p->deal->address}")
            ->line("Hi {$p->deal->name}, here is {$p->agent->name}'s proposal for selling {$p->deal->address}: the price, how we'd market it, and what it costs.")
            ->action('Read the proposal', $p->url())
            ->line("{$p->agent->name} will see when you open it.");
    }
}
