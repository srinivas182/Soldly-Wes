<?php

namespace App\Domain\Buyer\Push;

use App\Domain\Buyer\Models\PushSubscription;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Notification channel for web push. A notification using it implements
 * toWebPush(object $notifiable): array{title: string, body: string, url: string, tag?: string}.
 */
class WebPushChannel
{
    public function __construct(private readonly WebPush $push) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toWebPush')) {
            return;
        }
        /** @var array{title: string, body: string, url: string, tag?: string} $message */
        $message = $notification->toWebPush($notifiable);
        $sent = false;
        foreach (PushSubscription::query()->where('user_id', $notifiable->id)->get() as $subscription) {
            $sent = $this->push->send($subscription, $message) || $sent;
        }
        if ($sent && method_exists($notification, 'pushed')) {
            $notification->pushed();
        }
    }
}
