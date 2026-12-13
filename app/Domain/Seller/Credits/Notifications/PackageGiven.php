<?php

namespace App\Domain\Seller\Credits\Notifications;

use App\Domain\Seller\Credits\PackageCredit;
use App\Domain\Seller\Credits\PackageCredits;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A seller gave an agent a package they bought for their property (Sprint 30.3). */
class PackageGiven extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly PackageCredit $credit) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $credit = $this->credit->loadMissing(['package', 'buyer']);

        return (new MailMessage)
            ->subject("A seller has given you a paid package: {$credit->suburb_name}")
            ->line("{$credit->buyer->name} has bought the {$credit->package->name} package for {$credit->address()} and would like you to list it.")
            ->line('The package is already paid. If you accept, the listing starts in your account, ready for you to finish.')
            ->line('Please answer within '.PackageCredits::OFFER_DAYS.' days, or the package goes back to the seller.')
            ->action('Accept or decline', rtrim((string) config('app.url'), '/').'/packages');
    }
}
