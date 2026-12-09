<?php

namespace App\Domain\Inbox\Email;

/**
 * Just enough MIME to read an incoming email: headers, the plain-text body (or HTML turned into
 * text) and the new part of a reply without the quoted history.
 */
final class MimeMessage
{
    /**
     * @param  array<string, string>  $headers  lower-case names, decoded
     */
    private function __construct(public readonly array $headers, public readonly string $text) {}

    public static function parse(string $raw): self
    {
        [$headers, $body] = self::split($raw);
        $text = self::textOf($headers, $body);

        return new self($headers, $text);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** The bare address from a From, To or Reply-To header. */
    public static function address(?string $header): ?string
    {
        if ($header === null) {
            return null;
        }
        if (preg_match('/<([^>]+)>/', $header, $m) === 1) {
            return mb_strtolower(trim($m[1]));
        }
        $first = trim(explode(',', $header)[0]);

        return filter_var($first, FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($first) : null;
    }

    /** The display name from a From header. */
    public static function displayName(?string $header): ?string
    {
        if ($header === null || preg_match('/^\s*"?([^"<]+?)"?\s*</', $header, $m) !== 1) {
            return null;
        }

        return trim($m[1]) !== '' ? trim($m[1]) : null;
    }

    /** The new text of a reply: quoted history, signatures and "On … wrote:" lines removed. */
    public function replyText(): string
    {
        $lines = preg_split('/\r?\n/', $this->text) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (preg_match('/^(On .{4,200}wrote:|-----\s*Original Message|From: .+@|Sent from my |_{5,})/i', $trimmed) === 1) {
                break;
            }
            if (str_starts_with($trimmed, '>')) {
                continue;
            }
            if ($trimmed === '--' || $trimmed === '-- ') {
                break;
            }
            $out[] = rtrim($line);
        }

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $out)) ?? '');
    }

    /**
     * @return array{0: array<string, string>, 1: string}
     */
    private static function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        $head = $pos === false ? $raw : substr($raw, 0, $pos);
        $body = $pos === false ? '' : substr($raw, $pos + 2);
        $head = preg_replace("/\n[ \t]+/", ' ', $head) ?? $head; // unfold
        $headers = [];
        foreach (explode("\n", $head) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $name = strtolower(trim($name));
                $headers[$name] ??= self::decodeHeader(trim($value));
            }
        }

        return [$headers, $body];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private static function textOf(array $headers, string $body): string
    {
        $type = strtolower($headers['content-type'] ?? 'text/plain');
        if (str_starts_with($type, 'multipart/') && preg_match('/boundary="?([^";]+)"?/i', $headers['content-type'] ?? '', $m) === 1) {
            $plain = null;
            $html = null;
            foreach (explode('--'.$m[1], $body) as $part) {
                $part = ltrim($part, "\n");
                if ($part === '' || str_starts_with($part, '--')) {
                    continue;
                }
                [$partHeaders, $partBody] = self::split($part);
                $partType = strtolower($partHeaders['content-type'] ?? 'text/plain');
                if (str_contains(strtolower($partHeaders['content-disposition'] ?? ''), 'attachment')) {
                    continue;
                }
                if (str_starts_with($partType, 'multipart/')) {
                    $plain ??= self::textOf($partHeaders, $partBody);
                } elseif (str_starts_with($partType, 'text/plain')) {
                    $plain ??= self::decode($partHeaders, $partBody);
                } elseif (str_starts_with($partType, 'text/html')) {
                    $html ??= self::decode($partHeaders, $partBody);
                }
            }

            return trim($plain ?? ($html !== null ? self::htmlToText($html) : ''));
        }
        $decoded = self::decode($headers, $body);

        return trim(str_starts_with($type, 'text/html') ? self::htmlToText($decoded) : $decoded);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private static function decode(array $headers, string $body): string
    {
        $encoding = strtolower(trim($headers['content-transfer-encoding'] ?? ''));
        $body = match ($encoding) {
            'base64' => (string) base64_decode(preg_replace('/\s+/', '', $body) ?? '', false),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
        if (preg_match('/charset="?([^";\s]+)"?/i', $headers['content-type'] ?? '', $m) === 1 && strtolower($m[1]) !== 'utf-8') {
            $converted = @mb_convert_encoding($body, 'UTF-8', $m[1]);
            $body = is_string($converted) ? $converted : $body;
        }

        return $body;
    }

    private static function decodeHeader(string $value): string
    {
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return is_string($decoded) ? $decoded : $value;
    }

    private static function htmlToText(string $html): string
    {
        $html = preg_replace(['/<(script|style)[^>]*>.*?<\/\1>/is', '/<br\s*\/?>/i', '/<\/(p|div|tr|h\d|li)>/i'], ['', "\n", "\n"], $html) ?? $html;

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
