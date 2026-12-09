<?php

namespace App\Domain\Proposals\Notifications;

use App\Domain\Proposals\Models\Proposal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the agent: the owner opened, accepted or asked about the proposal. */
class ProposalNews extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Proposal $proposal, public readonly string $what, public readonly ?string $text = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->proposal->loadMissing('deal');
        $url = url('/agent/pipeline/'.$p->pipeline_deal_id);

        return match ($this->what) {
            'opened' => (new MailMessage)->subject("{$p->deal->name} opened your proposal")->line("{$p->deal->name} just opened your proposal for {$p->deal->address}. A good moment to call.")->action('See the prospect', $url),
            'accepted' => (new MailMessage)->subject("{$p->deal->name} accepted your proposal")->line("{$p->deal->name} wants to go ahead with {$p->deal->address}. Send the listing authority next.")->action('See the prospect', $url),
            default => (new MailMessage)->subject("A question from {$p->deal->name}")->line("About {$p->deal->address}:")->line((string) $this->text)->action('See the prospect', $url),
        };
    }
}
