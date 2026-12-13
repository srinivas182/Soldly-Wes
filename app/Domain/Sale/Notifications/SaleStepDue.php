<?php

namespace App\Domain\Sale\Notifications;

use App\Domain\Sale\Models\SaleMilestone;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A step to settlement is due soon. */
class SaleStepDue extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SaleMilestone $milestone, public readonly string $label, public readonly string $link) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->milestone->sale->listing->displayAddress();
        $when = $this->milestone->due_at?->copy()->setTimezone((string) (config('sale.timezones.'.$this->milestone->sale->state) ?? 'Australia/Sydney'))->format('l j F, g:ia');

        return (new MailMessage)->subject("{$this->label}: due {$when}")
            ->line("For the sale of {$address}: \"{$this->label}\" is due {$when}.")
            ->line('If it is done, mark it done so everyone on the sale can see. If it won\'t happen in time, talk to the conveyancers now.')
            ->action('See the steps', $this->link)
            ->line(Brand::name().' never asks for bank details. Confirm any payment instructions by phone with your conveyancer.');
    }
}
