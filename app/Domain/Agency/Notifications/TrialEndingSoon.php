<?php

namespace App\Domain\Agency\Notifications;

use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Move\AgencyMoves;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent 7, 3 and 1 days before a card-free trial ends. */
class TrialEndingSoon extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly AgencySubscription $subscription, public readonly int $daysLeft) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = $this->daysLeft === 1 ? '1 day' : "{$this->daysLeft} days";
        $plan = $this->subscription->plan;

        $mail = (new MailMessage)
            ->subject('Your '.Brand::name()." trial ends in {$days}")
            ->line('Your free trial of '.Brand::name()." {$plan->name} ends in {$days}.");
        $move = $this->moveLine();
        if ($move !== null) {
            $mail->line($move);
        }

        return $mail
            ->line('Add a card to keep your storefront taking new sellers. Everything you have set up stays exactly as it is.')
            ->action('Add a card', rtrim((string) config('app.url'), '/').'/agency/billing')
            ->line('No card, no charge. If you do nothing, your storefront pauses: live listings stay live and new ones wait until you subscribe.');
    }

    /** How far the agency's move from its old system has got (Sprint 34.4), if it is moving. */
    public function moveLine(): ?string
    {
        $agency = $this->subscription->agency;
        $moves = app(AgencyMoves::class);
        $move = $moves->for($agency);
        if ($move === null) {
            return null;
        }
        $progress = $moves->progress($agency, $move);
        $counts = $progress['counts'];
        $brought = array_filter([
            $counts['contacts'] > 0 ? number_format($counts['contacts']).' contacts' : null,
            $counts['waiting'] + $counts['live'] > 0 ? number_format($counts['waiting'] + $counts['live']).' listings' : null,
            $counts['history'] > 0 ? number_format($counts['history']).' past sales and leases' : null,
        ]);

        return 'Your move from '.$moves->sourceLabel($move).": {$progress['done']} of {$progress['total']} steps done"
            .($brought !== [] ? ', with '.implode(', ', $brought).' brought in' : '').'. '
            .($progress['done'] < $progress['total'] ? 'Pick up where you left off at '.rtrim((string) config('app.url'), '/').'/agency/move' : 'Everything is moved.');
    }
}
