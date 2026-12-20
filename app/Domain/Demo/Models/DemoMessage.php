<?php

namespace App\Domain\Demo\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something the demo site would have sent (Sprint 14.6).
 *
 * @property int $id
 * @property string $kind
 * @property string|null $to
 * @property string|null $subject
 * @property string|null $body
 * @property string|null $host
 * @property string|null $method
 * @property string|null $path
 * @property array<string, mixed>|null $payload
 * @property Carbon|null $created_at
 */
class DemoMessage extends Model
{
    public const KINDS = ['email' => 'Email', 'sms' => 'Text message', 'whatsapp' => 'WhatsApp', 'portal' => 'Property portal', 'crm' => 'CRM', 'payment' => 'Payment', 'calendar' => 'Calendar', 'feed' => 'Feed upload', 'other' => 'Other service'];

    public const UPDATED_AT = null;

    protected $fillable = ['kind', 'to', 'subject', 'body', 'host', 'method', 'path', 'payload'];

    /** The message without the email template's boilerplate, for the "Messages sent" list. */
    public function readableBody(): ?string
    {
        if ($this->body === null || $this->kind !== 'email') {
            return $this->body;
        }
        $text = preg_replace([
            '/^\S+: https?:\/\/\S+\s*$/m',          // the header link line
            '/^#+\s*Hello!?\s*$/m',                    // greeting heading
            "/^If you['’]re having trouble.*?\)\s*$/ms", // button fallback paragraph
            '/^©.*$/m',
            '/^Regards,\s*\n.*$/m',
            '/^-{3,}\s*$/m',
            '/\[([^\]]+)\]\((https?:[^)]+)\)/',     // markdown links: keep the words
        ], ['', '', '', '', '', '', '$1'], $this->body) ?? $this->body;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    /**
     * The links in an email (confirm, accept the invitation, reset the password...), so testers can open
     * or copy them from Messages sent without digging through the email (QA round 4). Skips the logo's
     * home link, unsubscribe and privacy links, and anything that isn't a web address.
     *
     * @return list<array{label: string, url: string}>
     */
    public function links(): array
    {
        if ($this->kind !== 'email') {
            return [];
        }
        $found = [];
        $html = $this->payload['html'] ?? null;
        if (is_string($html) && $html !== '') {
            $dom = new \DOMDocument;
            $previous = libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            foreach ($dom->getElementsByTagName('a') as $a) {
                $found[] = [trim(preg_replace('/\s+/u', ' ', $a->textContent) ?? ''), trim($a->getAttribute('href'))];
            }
        }
        if ($found === [] && is_string($this->body)) {
            preg_match_all('/\[([^\]]+)\]\((https?:[^)\s]+)\)|(https?:\/\/[^\s)<>"]+)/', $this->body, $m, PREG_SET_ORDER);
            foreach ($m as $match) {
                $found[] = ($match[3] ?? '') !== '' ? ['', $match[3]] : [$match[1] ?? '', $match[2] ?? ''];
            }
        }

        $links = [];
        foreach ($found as [$label, $url]) {
            $path = (string) parse_url($url, PHP_URL_PATH);
            if (! preg_match('#^https?://#i', $url) || preg_match('/unsubscribe|privacy|preferences/i', $url.' '.$label) === 1) {
                continue;
            }
            if (($path === '' || $path === '/') && parse_url($url, PHP_URL_QUERY) === null) {
                continue; // the logo's home link
            }
            if (isset($links[$url])) {
                if ($links[$url]['label'] === 'Link' && $label !== '') {
                    $links[$url]['label'] = $label;
                }

                continue;
            }
            $links[$url] = ['label' => $label !== '' && $label !== $url ? mb_substr($label, 0, 60) : 'Link', 'url' => $url];
        }

        return array_slice(array_values($links), 0, 4);
    }

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
