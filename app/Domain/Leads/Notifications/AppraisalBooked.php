<?php

namespace App\Domain\Leads\Notifications;

use App\Domain\Agency\Models\Agency;
use App\Domain\Brand\BrandedMail;
use App\Domain\Leads\Models\Appraisal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the owner: their appraisal is booked (or tomorrow). */
class AppraisalBooked extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Appraisal $appraisal, public readonly bool $reminder) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->appraisal->loadMissing(['deal', 'agent']);
        $tz = (string) config('sale.timezones.'.strtoupper((string) ($a->deal->suburb->state ?? 'NSW')), 'Australia/Sydney');
        $when = $a->starts_at->copy()->setTimezone($tz)->format('l j F, g:ia');

        return BrandedMail::for(Agency::query()->find($a->deal->agency_id), $a->deal->office_id)->subject($this->reminder ? 'Reminder: your appraisal tomorrow' : 'Your appraisal is booked')
            ->line(($this->reminder ? 'A reminder: ' : '')."{$a->agent->name} will appraise {$a->deal->address} on {$when}.")
            ->line("Where: {$a->location}.")
            ->line('If you need to change the time, reply to this email or call your agent.');
    }
}
