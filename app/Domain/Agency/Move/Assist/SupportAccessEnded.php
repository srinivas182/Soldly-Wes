<?php

namespace App\Domain\Agency\Move\Assist;

use App\Support\Brand;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** When Soldly's access ends: everything the team did, for the principal (Sprint 34.5). */
class SupportAccessEnded extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<array{at: string, who: string, did: string}>  $activity */
    public function __construct(public readonly SupportGrant $grant, public readonly array $activity) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(Brand::name().'\'s access to your back office has ended')
            ->line(Brand::name().'\'s support team no longer has access to your back office'.($this->grant->status === 'expired' ? ' (the 7 days ran out).' : '.'));
        if ($this->activity === []) {
            $mail->line('They didn\'t make any changes.');
        } else {
            $mail->line('Here is everything they did:');
            foreach (array_reverse(array_slice($this->activity, 0, 50)) as $a) {
                $mail->line(Carbon::parse($a['at'])->setTimezone('Australia/Sydney')->format('j M, g:ia').': '.$a['who'].' '.$a['did'].'.');
            }
        }

        return $mail->action('See your move', rtrim((string) config('app.url'), '/').'/agency/move')
            ->line('Need more help? You can give access again from the move page at any time.');
    }
}
