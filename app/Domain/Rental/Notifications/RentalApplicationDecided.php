<?php

namespace App\Domain\Rental\Notifications;

use App\Domain\Rental\Models\RentalApplication;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The decision on a rental application (Sprint 17.4). Approved: the landlord's message and next
 * steps. Not successful: a kind, general note, never the reasons.
 */
class RentalApplicationDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly RentalApplication $application) {}

    private function storefrontUrl(string $path): string
    {
        $listing = $this->application->listing;
        $storefront = $listing?->agency_id !== null ? Storefront::query()->where('agency_id', $listing->agency_id)->first() : Storefront::query()->where('is_house', true)->first();

        return $storefront !== null ? $storefront->url($path) : url($path);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->application->listing?->displayAddress() ?? 'the home';
        $name = explode(' ', trim((string) ($this->application->snapshot['name'] ?? '')))[0] ?: 'there';
        $mail = (new MailMessage)->greeting("Hello {$name},");
        if ($this->application->status === 'approved') {
            $mail->subject("Good news: your application for {$address}")->line("Your application for {$address} has been approved.");
            if (filled($this->application->decision_message)) {
                $mail->line('Their message: '.$this->application->decision_message);
            }

            return $mail->line('They will be in touch about signing the lease and paying the bond. Please only pay into an account you have confirmed by phone with them.');
        }

        return $mail->subject("Your application for {$address}")
            ->line("Thank you for applying for {$address}. This time, another applicant was chosen.")
            ->line('Your saved application is ready to use for your next home.')
            ->action('Find another home', $this->storefrontUrl('/properties?type=rent'));
    }
}
