<?php

namespace App\Domain\Messaging\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

/**
 * Email through Brevo's transactional API (Sprint 28.1), set up in Admin › Integrations.
 * https://developers.brevo.com/reference/sendtransacemail
 */
class BrevoTransport extends AbstractTransport
{
    public const URL = 'https://api.brevo.com/v3/smtp/email';

    public function __construct(private readonly string $key)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        if (! $original instanceof Message) {
            throw new TransportException('Brevo can only send complete email messages.');
        }
        $email = MessageConverter::toEmail($original);
        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();
        $people = fn (array $addresses) => array_values(array_map(fn (Address $a) => array_filter(['email' => $a->getAddress(), 'name' => $a->getName() ?: null]), $addresses));

        $payload = array_filter([
            'sender' => array_filter(['email' => $from->getAddress(), 'name' => $from->getName() ?: null]),
            'to' => $people($email->getTo()),
            'cc' => $people($email->getCc()) ?: null,
            'bcc' => $people($email->getBcc()) ?: null,
            'replyTo' => ($reply = $email->getReplyTo()[0] ?? null) !== null ? array_filter(['email' => $reply->getAddress(), 'name' => $reply->getName() ?: null]) : null,
            'subject' => (string) $email->getSubject(),
            'htmlContent' => is_string($html = $email->getHtmlBody()) ? $html : null,
            'textContent' => is_string($text = $email->getTextBody()) ? $text : null,
            'attachment' => array_values(array_map(fn ($part) => ['name' => (string) ($part->getFilename() ?? 'attachment'), 'content' => base64_encode($part->getBody())], $email->getAttachments())) ?: null,
        ], fn ($v) => $v !== null && $v !== []);
        if (! isset($payload['htmlContent']) && ! isset($payload['textContent'])) {
            $payload['textContent'] = ' ';
        }

        try {
            $response = Http::timeout(20)->withHeaders(['api-key' => $this->key])->acceptJson()->post(self::URL, $payload);
        } catch (Throwable $e) {
            throw new TransportException('Brevo could not be reached: '.$e->getMessage(), 0, $e);
        }
        if (! $response->successful()) {
            throw new TransportException('Brevo refused the email ('.$response->status().'): '.mb_substr((string) ($response->json('message') ?? $response->body()), 0, 300));
        }
        if (is_string($id = $response->json('messageId'))) {
            $message->setMessageId(trim($id, '<>'));
        }
    }

    public function __toString(): string
    {
        return 'brevo+api://api.brevo.com';
    }
}
