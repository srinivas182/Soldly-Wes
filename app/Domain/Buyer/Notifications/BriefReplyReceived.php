<?php

namespace App\Domain\Buyer\Notifications;

use App\Domain\Buyer\Models\BriefReply;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Someone answered the buyer's brief with a home. They don't know who the buyer is. */
class BriefReplyReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly BriefReply $reply) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $base = rtrim((string) config('app.url'), '/');
        $what = match ($this->reply->kind) {
            'preview' => 'a home that is not on the market yet',
            'offmarket' => 'an off-market home',
            default => 'a home for sale',
        };

        return (new MailMessage)
            ->subject('A home for your brief')
            ->line('A '.($this->reply->agency_id !== null ? 'local agency' : 'seller')." answered your buyer brief with {$what}. They don't know who you are.")
            ->action('See it', $base.'/buyer/briefs')
            ->line('If you are interested, tell them from your account and they will get your name and email. If not, you need not do anything.');
    }
}
