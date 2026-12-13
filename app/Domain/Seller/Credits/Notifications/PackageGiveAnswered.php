<?php

namespace App\Domain\Seller\Credits\Notifications;

use App\Domain\Seller\Credits\PackageCredit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The agent accepted or declined the package the seller gave them, or didn't answer in time (Sprint 30.3). */
class PackageGiveAnswered extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $answer  accepted, declined or expired
     */
    public function __construct(public readonly PackageCredit $credit, public readonly string $answer, public readonly string $agentName = '') {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $credit = $this->credit->loadMissing(['offeredUser']);
        $agent = $this->agentName !== '' ? $this->agentName : ($credit->offeredUser->name ?? 'The agent');
        $url = rtrim((string) config('app.url'), '/').'/packages';

        return match ($this->answer) {
            'accepted' => (new MailMessage)
                ->subject("{$agent} accepted your package")
                ->line("{$agent} accepted the package for {$credit->address()} and is setting up your listing.")
                ->line('They will be in touch. You can follow the listing from your account.')
                ->action('See my packages', $url),
            'declined' => (new MailMessage)
                ->subject("{$agent} can't take on your property")
                ->line("{$agent} declined the package for {$credit->address()}. It's back with you, still paid.")
                ->line('You can give it to another agent, or list the property yourself.')
                ->action('Choose what to do', $url),
            default => (new MailMessage)
                ->subject('Your package is back with you')
                ->line("{$agent} didn't answer in time, so the package for {$credit->address()} is back with you, still paid.")
                ->line('You can give it to another agent, or list the property yourself.')
                ->action('Choose what to do', $url),
        };
    }
}
