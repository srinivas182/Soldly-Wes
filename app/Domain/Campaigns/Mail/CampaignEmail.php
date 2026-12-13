<?php

namespace App\Domain\Campaigns\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * One campaign email to one contact (Sprint 12.5), with the one-click unsubscribe headers mail
 * apps show next to the sender (RFC 8058).
 */
class CampaignEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $title, public readonly string $body, public readonly string $fromAddress, public readonly string $fromName, public readonly string $unsubscribeUrl, public readonly ?string $replyToAddress = null, public readonly ?string $reference = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address($this->fromAddress, $this->fromName), replyTo: $this->replyToAddress !== null ? [new Address($this->replyToAddress)] : [], subject: $this->title);
    }

    public function headers(): Headers
    {
        return new Headers(text: array_filter(['List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click', 'X-Soldly-Ref' => $this->reference])); // the reference matches SES delivery reports to the send (Sprint 33.6)
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->body);
    }
}
