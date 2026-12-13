<?php

namespace App\Domain\Inbox\Mail;

use App\Domain\Agency\Models\Agency;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Messaging\EmailDomains;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * A reply to a buyer. Sent from SoldSolo's address in the agency's or seller's name; replies go to
 * the conversation's own address. A private seller's own email never appears.
 */
class ConversationMessageMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Message $message) {}

    public function envelope(): Envelope
    {
        $conversation = $this->message->conversation;
        $reply = $conversation?->replyAddress();

        // Agency replies come from the agency's own sending domain once verified (Sprint 12.4).
        $agency = $conversation?->agency_id !== null && $conversation->owner_user_id === null && $this->message->sender_kind !== 'ai'
            ? Agency::query()->find($conversation->agency_id) : null;

        return new Envelope(
            from: new Address(EmailDomains::fromAddress($agency), $this->senderName()),
            replyTo: $reply !== null ? [new Address($reply, $this->senderName())] : [],
            subject: is_string($this->message->meta['subject'] ?? null) ? (string) $this->message->meta['subject'] : 'Re: '.($conversation->subject ?? 'Your enquiry'), // Sprint 33.4: a plan's own subject
        );
    }

    public function headers(): Headers
    {
        $domain = (string) (config('inbox.inbound_domain') ?: parse_url((string) config('app.url'), PHP_URL_HOST));

        $text = ['X-Soldly-Conversation' => (string) $this->message->conversation_id];
        if (is_string($this->message->meta['unsubscribe'] ?? null)) { // Sprint 33.4: one-click unsubscribe from a follow-up plan
            $text['List-Unsubscribe'] = '<'.$this->message->meta['unsubscribe'].'>';
            $text['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';
        }

        return new Headers(messageId: "m-{$this->message->id}@{$domain}", text: $text);
    }

    public function content(): Content
    {
        $conversation = $this->message->conversation;
        $listing = $conversation?->listing;
        $url = null;
        if ($listing !== null && in_array($listing->status, PublicListings::VISIBLE, true)) {
            $url = app(PublicListings::class)->absoluteUrl($listing);
        }

        return new Content(text: 'mail.conversation-message', with: [
            'body' => $this->message->body,
            'sender' => $this->senderName(),
            'listingUrl' => $url,
            'address' => $listing?->displayAddress(),
            'unsubscribe' => is_string($this->message->meta['unsubscribe'] ?? null) ? $this->message->meta['unsubscribe'] : null,
        ]);
    }

    private function senderName(): string
    {
        $conversation = $this->message->conversation;
        $listing = $conversation?->listing;
        if ($this->message->sender_kind === 'ai') {
            return 'Assistant for '.($listing?->displayAddress() ?? 'the property').' ('.Brand::name().')';
        }
        if ($conversation?->owner_user_id !== null) {
            return 'Seller of '.($listing?->displayAddress() ?? 'the property').' via '.Brand::name();
        }
        $agency = $conversation?->agency_id !== null ? Agency::query()->find($conversation->agency_id) : null;
        $person = $this->message->sender?->name;

        return trim(($person !== null ? $person.', ' : '').($agency->name ?? Brand::name()), ', ');
    }
}
