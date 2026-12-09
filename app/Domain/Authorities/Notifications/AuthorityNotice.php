<?php

namespace App\Domain\Authorities\Notifications;

use App\Domain\Authorities\Models\ListingAuthority;
use App\Domain\Brand\BrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Listing authority emails: the NSW guide first, price updates, signed, and ending soon. */
class AuthorityNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $lines
     */
    public function __construct(public readonly ListingAuthority $authority, public readonly string $what, public readonly array $lines, public readonly ?string $attachment = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->authority->deal->address;
        $mail = BrandedMail::for($this->authority->agency, $this->authority->listing?->office_id)->subject(match ($this->what) {
            'guide' => "Before you sign: your agency agreement for {$address}",
            'price' => "Updated estimated selling price: {$address}",
            'signed' => "Signed: listing authority for {$address}",
            default => "Authority ending soon: {$address}",
        });
        foreach (array_filter($this->lines) as $line) {
            $mail->line($line);
        }
        if ($this->attachment !== null) {
            $mail->attachData($this->attachment, 'proposed-agency-agreement.pdf', ['mime' => 'application/pdf']);
        }

        return $mail;
    }
}
