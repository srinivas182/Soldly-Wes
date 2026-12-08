<?php

namespace App\Domain\Valuation\Notifications;

use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\Models\PropertyTrack;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The monthly estimate email for a tracked property, with a one-click stop link.
 */
class MonthlyEstimate extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly PriceEstimate $estimate) {}

    /**
     * @return list<string>
     */
    public function via(PropertyTrack $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(PropertyTrack $notifiable): MailMessage
    {
        $e = $this->estimate;
        $mail = (new MailMessage)->subject("This month's estimate for {$notifiable->address_label}");

        if ($e->hasEstimate()) {
            $mail->line(sprintf('Estimated range: $%s to $%s (%s).', number_format((int) $e->low), number_format((int) $e->high), $e->confidence?->label() ?? 'Low confidence'))
                ->line('Source: '.$e->source_label.($e->is_suburb_median ? '. This is a suburb median, not an estimate for your property.' : '.'));
        } else {
            $mail->line("We couldn't get an estimate for your property this month. A free price review from a local agent can help.");
        }

        return $mail
            ->action('See the full estimate', rtrim($notifiable->storefront?->url() ?? (string) config('app.url'), '/').'/estimate/'.$e->public_id)
            ->line('An estimate is a guide, not a valuation.')
            ->line('Stop these emails: '.TrackLinks::stop($notifiable));
    }
}
