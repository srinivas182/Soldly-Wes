<?php

namespace App\Domain\Demo;

use App\Domain\Demo\Models\DemoMessage;
use Closure;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * In demo mode, emails are kept for "Messages sent" instead of being sent (Sprint 14.6). With SOLDLY_DEMO_REAL_EMAIL
 * (Sprint 53.1) a copy is kept and the email also goes out through the real mailer, unless it is to a made-up address.
 */
class DemoMailTransport extends AbstractTransport
{
    /** Made-up addresses the demo uses: never sent for real. */
    private const FAKE = ['.test', '.example', '.invalid', '.localhost'];

    /** @param  (Closure(): (TransportInterface|null))|null  $real  the site's own mailer when emails go out for real, else null */
    public function __construct(private readonly ?Closure $real = null)
    {
        parent::__construct();
    }

    /** True when the address is not one of the demo's made-up ones (Sprint 54.2). */
    public static function isReal(string $address): bool
    {
        $domain = strtolower(substr(strrchr($address, '@') ?: '', 1));
        foreach (self::FAKE as $fake) {
            if ($domain === '' || str_ends_with($domain, $fake)) {
                return false;
            }
        }

        return true;
    }

    /** True when every recipient is a real address. */
    public static function allReal(Email $email): bool
    {
        $to = [...$email->getTo(), ...$email->getCc(), ...$email->getBcc()];
        foreach ($to as $address) {
            if (! self::isReal($address->getAddress())) {
                return false;
            }
        }

        return $to !== [];
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        if (! $original instanceof Message) {
            return;
        }
        $email = MessageConverter::toEmail($original);
        $sent = false;
        $real = $this->real !== null && self::allReal($email) ? ($this->real)() : null;
        if ($real !== null) {
            $real->send($original, $message->getEnvelope());
            $sent = true;
        }
        DemoMessage::query()->create([
            'kind' => 'email',
            'to' => mb_substr(implode(', ', array_map(fn (Address $a) => $a->getAddress(), $email->getTo())), 0, 255),
            'subject' => mb_substr((string) $email->getSubject(), 0, 255),
            'body' => $this->text($email),
            'payload' => ['html' => is_string($email->getHtmlBody()) ? mb_substr($email->getHtmlBody(), 0, 200000) : null,
                'from' => implode(', ', array_map(fn (Address $a) => $a->toString(), $email->getFrom())),
                'attachments' => array_map(fn ($a) => $a->getFilename(), $email->getAttachments()),
                'sent' => $sent], // Sprint 53.1: it went out for real too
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
