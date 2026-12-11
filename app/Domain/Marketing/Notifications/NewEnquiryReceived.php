<?php

namespace App\Domain\Marketing\Notifications;

use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the SoldSolo team about a new enquiry from the public site.
 */
class NewEnquiryReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly PartnerEnquiry $enquiry) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $e = $this->enquiry;
        $subject = $e->type === EnquiryType::Partner
            ? 'New agency enquiry: '.($e->agency_name ?? $e->name)
            : 'New enquiry from '.$e->name;

        $mail = (new MailMessage)
            ->subject($subject)
            ->replyTo($e->email, $e->name)
            ->line('Name: '.$e->name)
            ->line('Email: '.$e->email);

        if ($e->phone !== null) {
            $mail->line('Phone: '.$e->phone);
        }
        if ($e->agency_name !== null) {
            $mail->line('Agency: '.$e->agency_name.($e->offices !== null ? " ({$e->offices} offices)" : '').($e->state !== null ? ", {$e->state}" : ''));
        }
        if ($e->message !== null) {
            $mail->line('Message: '.$e->message);
        }

        return $mail->action('Open enquiries', route('admin.enquiries.index'));
    }
}
