<?php

namespace App\Domain\Buyer\Notifications;

use App\Domain\Buyer\Models\AlertDelivery;
use App\Domain\Buyer\Push\WebPushChannel;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A home the buyer saved changed: a new price, an inspection, under offer, sold, or back on the
 * market. Sent by email, and to the buyer's phone if they turned on notifications.
 */
class SavedHomeChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly AlertDelivery $delivery) {}

    /**
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', WebPushChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        /** @var Listing $listing */
        $listing = $this->delivery->listing;
        $base = rtrim((string) config('app.url'), '/');

        return (new MailMessage)
            ->subject("{$listing->displayAddress()}: {$this->delivery->summary}")
            ->line("A home you saved has changed: {$this->delivery->summary}.")
            ->action('See the home', $this->delivery->url())
            ->line('You get this because you saved this home on '.Brand::name().'.')
            ->line("[Stop updates about saved homes]({$base}/buyer/saved) · [Stop all alert emails]({$base}/buyer/ready)");
    }

    /**
     * @return array{title: string, body: string, url: string, tag: string}
     */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => (string) $this->delivery->listing?->displayAddress(),
            'body' => (string) $this->delivery->summary,
            'url' => $this->delivery->url(),
            'tag' => 'saved-'.$this->delivery->listing_id,
        ];
    }

    public function pushed(): void
    {
        $this->delivery->forceFill(['pushed_at' => now()])->save();
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User;
    }
}
