<?php

namespace App\Domain\Pdf;

/**
 * Reads and writes PDF values (ISO 32000-1, section 7.3): dictionaries, arrays, names, strings,
 * numbers, booleans, null and references. Enough to rewrite page and catalog dictionaries.
 */
final class PdfSyntax
{
    private const WHITESPACE = " \t\r\n\f\0";

    private const DELIMITERS = '()<>[]{}/%';

    /**
     * Parse one value starting at $pos. $pos moves past it.
     */
    public static function parse(string $s, int &$pos): mixed
    {
        self::skip($s, $pos);
        $c = $s[$pos] ?? '';

        if ($c === '<' && ($s[$pos + 1] ?? '') === '<') {
            $pos += 2;
            $items = [];
            while (true) {
                self::skip($s, $pos);
                if (substr($s, $pos, 2) === '>>') {
                    $pos += 2;

                    return new PdfDict($items);
                }
                if (($s[$pos] ?? '') !== '/') {
                    throw new PdfException('Expected a name in a dictionary at '.$pos);
                }
                $key = self::parse($s, $pos);
                $items[$key instanceof PdfName ? $key->name : ''] = self::parse($s, $pos);
            }
        }
        if ($c === '[') {
            $pos++;
            $items = [];
            while (true) {
                self::skip($s, $pos);
                if (($s[$pos] ?? '') === ']') {
                    $pos++;

                    return $items;
                }
                if ($pos >= strlen($s)) {
                    throw new PdfException('Unterminated array');
                }
                $items[] = self::parse($s, $pos);
            }
        }
        if ($c === '/') {
            $pos++;
            $start = $pos;
            while ($pos < strlen($s) && ! str_contains(self::WHITESPACE.self::DELIMITERS, $s[$pos])) {
                $pos++;
            }

            return new PdfName((string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn ($m) => chr((int) hexdec($m[1])), substr($s, $start, $pos - $start)));
        }
        if ($c === '(') {
            return new PdfString(self::literal($s, $pos));
        }
        if ($c === '<') {
            $end = strpos($s, '>', $pos);
            if ($end === false) {
                throw new PdfException('Unterminated hex string');
            }
            $hex = (string) preg_replace('/[^0-9A-Fa-f]/', '', substr($s, $pos + 1, $end - $pos - 1));
            $pos = $end + 1;

            return new PdfString((string) hex2bin(strlen($hex) % 2 ? $hex.'0' : $hex), true);
        }

        // A number, a reference ("12 0 R"), or a keyword.
        if (preg_match('/\G[+-]?(\d+\.?\d*|\.\d+)/', $s, $m, 0, $pos)) {
            $pos += strlen($m[0]);
            if (preg_match('/\G\s+(\d+)\s+R(?![A-Za-z])/', $s, $r, 0, $pos) && ctype_digit($m[0])) {
                $pos += strlen($r[0]);

                return new PdfRef((int) $m[0], (int) $r[1]);
            }

            return str_contains($m[0], '.') ? (float) $m[0] : (int) $m[0];
        }
        if (preg_match('/\G(true|false|null)/', $s, $m, 0, $pos)) {
            $pos += strlen($m[0]);

            return match ($m[0]) {
                'true' => true,
                'false' => false,
                default => null,
            };
        }

        throw new PdfException('Unexpected PDF syntax at '.$pos);
    }

    public static function skip(string $s, int &$pos): void
    {
        $len = strlen($s);
        while ($pos < $len) {
            if (str_contains(self::WHITESPACE, $s[$pos])) {
                $pos++;
            } elseif ($s[$pos] === '%') {
                while ($pos < $len && $s[$pos] !== "\n" && $s[$pos] !== "\r") {
                    $pos++;
                }
            } else {
                return;
            }
        }
    }

    private static function literal(string $s, int &$pos): string
    {
        $pos++;
        $depth = 1;
        $out = '';
        $len = strlen($s);
        while ($pos < $len) {
            $c = $s[$pos++];
            if ($c === '\\') {
                $n = $pos < $len ? $s[$pos++] : '';
                $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", '(' => '(', ')' => ')', '\\' => '\\'];
                if (isset($map[$n])) {
                    $out .= $map[$n];
                } elseif ($n >= '0' && $n <= '7') {
                    $oct = $n;
                    while (strlen($oct) < 3 && ($s[$pos] ?? '') >= '0' && ($s[$pos] ?? '') <= '7') {
                        $oct .= $s[$pos++];
                    }
                    $out .= chr(octdec($oct) & 0xFF);
                } elseif ($n === "\r") {
                    if (($s[$pos] ?? '') === "\n") {
                        $pos++;
                    }
                } elseif ($n !== "\n") {
                    $out .= $n;
                }
            } elseif ($c === '(') {
                $depth++;
                $out .= $c;
            } elseif ($c === ')') {
                if (--$depth === 0) {
                    return $out;
                }
                $out .= $c;
            } else {
                $out .= $c;
            }
        }

        throw new PdfException('Unterminated string');
    }

    public static function write(mixed $v): string
    {
        return match (true) {
            $v instanceof PdfRaw => $v->syntax,
            $v instanceof PdfDict => '<< '.implode(' ', array_map(fn ($k, $x) => self::name((string) $k).' '.self::write($x), array_keys($v->items), $v->items)).' >>',
            is_array($v) => '['.implode(' ', array_map(self::write(...), $v)).']',
            $v instanceof PdfName => self::name($v->name),
            $v instanceof PdfRef => "{$v->num} {$v->gen} R",
            $v instanceof PdfString => $v->hex || preg_match('/[^\x20-\x7E]/', $v->bytes) ? '<'.bin2hex($v->bytes).'>' : '('.strtr($v->bytes, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']).')',
            is_bool($v) => $v ? 'true' : 'false',
            $v === null => 'null',
            is_float($v) => rtrim(rtrim(sprintf('%.4F', $v), '0'), '.'),
            is_int($v) => (string) $v,
            default => throw new PdfException('Cannot write this value'),
        };
    }

    private static function name(string $name): string
    {
        return '/'.preg_replace_callback('/[^!-~]|[#()<>\[\]{}\/%]/', fn ($m) => sprintf('#%02X', ord($m[0])), $name);
    }
}
