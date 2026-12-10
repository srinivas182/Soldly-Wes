<?php

namespace App\Domain\Demo;

use App\Domain\Demo\Models\DemoMessage;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/** In demo mode, emails are kept for "Messages sent" instead of being sent (Sprint 14.6). */
class DemoMailTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        if (! $original instanceof Message) {
            return;
        }
        $email = MessageConverter::toEmail($original);
        DemoMessage::query()->create([
            'kind' => 'email',
            'to' => mb_substr(implode(', ', array_map(fn (Address $a) => $a->getAddress(), $email->getTo())), 0, 255),
            'subject' => mb_substr((string) $email->getSubject(), 0, 255),
            'body' => $this->text($email),
            'payload' => ['html' => is_string($email->getHtmlBody()) ? mb_substr($email->getHtmlBody(), 0, 200000) : null,
                'from' => implode(', ', array_map(fn (Address $a) => $a->toString(), $email->getFrom())),
                'attachments' => array_map(fn ($a) => $a->getFilename(), $email->getAttachments())],
        ]);
    }

    private function text(Email $email): string
    {
        $text = $email->getTextBody();
        if (is_string($text) && trim($text) !== '') {
            return mb_substr($text, 0, 20000);
        }
        $html = (string) $email->getHtmlBody();
        $html = preg_replace('#<(style|script|head)[^>]*>.*?</\1>#is', '', $html) ?? $html;

        return mb_substr(trim(html_entity_decode(preg_replace("/\n\s*\n+/", "\n\n", strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</tr>', '</h1>', '</h2>'], "\n", $html))) ?? '')), 0, 20000);
    }

    public function __toString(): string
    {
        return 'demo';
    }
}
