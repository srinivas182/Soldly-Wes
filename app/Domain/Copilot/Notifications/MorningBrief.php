<?php

namespace App\Domain\Copilot\Notifications;

use App\Domain\Copilot\Models\CopilotRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** The 7am brief (Sprint 14.5): the one thing the copilot sends by itself, and only to the agent. */
class MorningBrief extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $requestId) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brief = CopilotRequest::query()->findOrFail($this->requestId);
        $mail = (new MailMessage)->subject('Your day: '.now('Australia/Sydney')->format('l j F'))->line((string) $brief->answer);
        $top = (array) ($brief->meta['top'] ?? []);
        if ($top !== []) {
            $mail->line('**What matters most today**');
            foreach ($top as $i => $t) {
                $mail->line(($i + 1).'. '.$t['title'].(($t['why'] ?? null) !== null ? ' ('.$t['why'].')' : ''));
            }
        }
        foreach ((array) ($brief->meta['appointments'] ?? []) as $a) {
            $mail->line('**'.Carbon::parse((string) $a['at'])->timezone('Australia/Sydney')->format('g:ia').' '.$a['kind'].': '.$a['title'].'**');
            if (($a['brief'] ?? '') !== '') {
                $mail->line((string) $a['brief']);
            }
        }

        return $mail->action('Open My day', url('/agent'));
    }
}
