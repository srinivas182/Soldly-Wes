<?php

namespace App\Domain\Voice\Notifications;

use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the private seller when this month's minutes or texts on their private number ran out (Sprint 71.11). */
class PrivateNumberLimitReached extends Notification
{
    use Queueable;

    /** @param  string  $what  minutes or texts */
    public function __construct(public readonly Listing $listing, public readonly string $what, public readonly ?SellerPackage $addon) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->listing->displayAddress();
        $first = trim(strtok((string) ($notifiable->name ?? ''), ' ') ?: '');
        $effect = $this->what === 'minutes'
            ? 'Buyers who call now reach our assistant, who answers their questions and passes their number to you.'
            : 'Buyers\' texts still arrive in your '.Brand::name().' inbox, but no more texts go out from your private number this month.';
        $mail = (new MailMessage)
            ->subject("Your private number for {$address} has used this month's {$this->what}")
            ->greeting($first !== '' ? "Hi {$first}," : 'Hello,')
            ->line("Your private number for {$address} has used this month's {$this->what}. {$effect}")
            ->line('Everything resets at the start of next month.');
        if ($this->addon !== null) {
            $price = '$'.number_format($this->addon->price_cents / 100, 2);
            $mail->line("To keep calls coming to your mobile and replies going out, add {$this->addon->line_minutes_month} more minutes and {$this->addon->line_texts_month} more texts for {$price}.")
                ->action('Add more calls and texts', url("/seller/listings/{$this->listing->public_id}/package?addon=number-top-up"));
        }

        return $mail;
    }
}
