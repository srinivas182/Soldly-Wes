<?php

namespace App\Domain\Pdf;

/**
 * Reads the structure of a PDF: its cross-reference sections (classic tables and xref streams,
 * following /Prev), its objects (including those packed in object streams) and its page tree.
 * Used to add to a PDF without changing a byte of the original (an incremental update).
 */
final class PdfReader
{
    /** @var array<int, array{type: int, offset?: int, stream?: int, index?: int, gen?: int}> */
    private array $entries = [];

    private PdfDict $trailer;

    private int $startxref;

    private bool $xrefStream = false;

    /** @var array<int, array<int, string>> decoded object streams: stream number => (index => object text) */
    private array $objectStreams = [];

    public function __construct(public readonly string $bytes)
    {
        if (! str_starts_with($bytes, '%PDF-')) {
            throw new PdfException('Not a PDF');
        }
        $at = strrpos($bytes, 'startxref');
        if ($at === false || ! preg_match('/startxref\s+(\d+)/', $bytes, $m, 0, $at)) {
            throw new PdfException('No startxref');
        }
        $this->startxref = (int) $m[1];
        $trailer = null;
        $seen = [];
        $offset = $this->startxref;
        while ($offset !== null && ! isset($seen[$offset])) {
            $seen[$offset] = true;
            $section = $this->section($offset);
            $trailer ??= $section;
            $hybrid = $section->get('XRefStm');
            if (is_int($hybrid) && ! isset($seen[$hybrid])) {
                $seen[$hybrid] = true;
                $this->section($hybrid);
            }
            $prev = $section->get('Prev');
            $offset = is_int($prev) ? $prev : null;
        }
        $this->trailer = $trailer ?? throw new PdfException('No trailer');
        $this->xrefStream = ! str_starts_with(ltrim(substr($bytes, $this->startxref, 20)), 'xref');
    }

    public function trailer(): PdfDict
    {
        return $this->trailer;
    }

    public function startxref(): int
    {
        return $this->startxref;
    }

    public function usesXrefStream(): bool
    {
        return $this->xrefStream;
    }

    public function encrypted(): bool
    {
        return $this->trailer->has('Encrypt');
    }

    public function size(): int
    {
        $size = $this->trailer->get('Size');

        return is_int($size) ? $size : (int) max(array_keys($this->entries ?: [0 => 0])) + 1;
    }

    public function root(): PdfDict
    {
        $root = $this->resolve($this->trailer->get('Root'));

        return $root instanceof PdfDict ? $root : throw new PdfException('No catalog');
    }

    /** Follow a reference (or return the value itself). */
    public function resolve(mixed $value): mixed
    {
        $guard = 0;
        while ($value instanceof PdfRef && $guard++ < 32) {
            $value = $this->object($value->num)['value'];
        }

        return $value;
    }

    /**
     * An object's value, and its raw (still encoded) stream when it has one.
     *
     * @return array{value: mixed, stream: string|null}
     */
    public function object(int $num): array
    {
        $entry = $this->entries[$num] ?? null;
        if ($entry === null || $entry['type'] === 0) {
            return ['value' => null, 'stream' => null];
        }
        if ($entry['type'] === 2) {
            $text = $this->objectStream((int) $entry['stream'])[(int) $entry['index']] ?? throw new PdfException("Object {$num} missing from its object stream");
            $pos = 0;

            return ['value' => PdfSyntax::parse($text, $pos), 'stream' => null];
        }

        return $this->objectAt((int) $entry['offset']);
    }

    /**
     * Every page in order, as [object number, dictionary].
     *
     * @return list<array{0: int, 1: PdfDict}>
     */
    public function pages(): array
    {
        $pages = [];
        $walk = function (mixed $node, int $depth) use (&$walk, &$pages): void {
            if (! $node instanceof PdfRef || $depth > 64) {
                return;
            }
            $dict = $this->resolve($node);
            if (! $dict instanceof PdfDict) {
                return;
            }
            if ($dict->name('Type') === 'Pages' || $dict->has('Kids')) {
                foreach ((array) $this->resolve($dict->get('Kids')) as $kid) {
                    $walk($kid, $depth + 1);
                }

                return;
            }
            $pages[] = [$node->num, $dict];
        };
        $walk($this->root()->get('Pages'), 0);

        return $pages;
    }

    /** A page attribute, inherited from the page tree when the page doesn't set it. */
    public function inherited(PdfDict $page, string $key): mixed
    {
        $node = $page;
        for ($i = 0; $i < 64 && $node instanceof PdfDict; $i++) {
            if ($node->has($key)) {
                return $this->resolve($node->get($key));
            }
            $node = $this->resolve($node->get('Parent'));
        }

        return null;
    }

    /** Decode a stream's data (FlateDecode, with PNG predictors). */
    public function decode(PdfDict $dict, string $data): string
    {
        $filter = $this->resolve($dict->get('Filter'));
        $filters = is_array($filter) ? $filter : ($filter === null ? [] : [$filter]);
        $parms = $this->resolve($dict->get('DecodeParms'));
        $parms = is_array($parms) ? ($parms[0] ?? null) : $parms;
        foreach ($filters as $f) {
            $name = $f instanceof PdfName ? $f->name : '';
            if ($name !== 'FlateDecode') {
                throw new PdfException("Unsupported filter {$name}");
            }
            $out = @gzuncompress($data);
            if ($out === false) {
                $out = @gzinflate(substr($data, 2));
            }
            if ($out === false) {
                throw new PdfException('Damaged compressed stream');
            }
            $data = $out;
            $parms = $this->resolve($parms);
            if ($parms instanceof PdfDict && (int) $parms->get('Predictor') >= 10) {
                $data = self::unpredict($data, (int) ($parms->get('Columns') ?? 1));
            }
        }

        return $data;
    }

    /** Undo the PNG row predictors used by xref streams. */
    public static function unpredict(string $data, int $columns): string
    {
        $out = '';
        $prev = str_repeat("\0", $columns);
        $row = $columns + 1;
        for ($i = 0; $i + $row <= strlen($data); $i += $row) {
            $type = ord($data[$i]);
            $line = substr($data, $i + 1, $columns);
            $cur = '';
            for ($j = 0; $j < $columns; $j++) {
                $x = ord($line[$j]);
                $a = $j > 0 ? ord($cur[$j - 1]) : 0;
                $b = ord($prev[$j]);
                $c = $j > 0 ? ord($prev[$j - 1]) : 0;
                $x = match ($type) {
                    1 => $x + $a,
                    2 => $x + $b,
                    3 => $x + intdiv($a + $b, 2),
                    4 => $x + self::paeth($a, $b, $c),
                    default => $x,
                };
                $cur .= chr($x & 0xFF);
            }
            $out .= $cur;
            $prev = $cur;
        }

        return $out;
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);

        return $pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c);
    }

    /** Read one cross-reference section, record its entries (newer sections win) and return its trailer. */
    private function section(int $offset): PdfDict
    {
        $pos = $offset;
        PdfSyntax::skip($this->bytes, $pos);
        if (substr($this->bytes, $pos, 4) === 'xref') {
            $pos += 4;
            while (preg_match('/\G\s*(\d+)\s+(\d+)\s*[\r\n]/', $this->bytes, $m, 0, $pos)) {
                $pos += strlen($m[0]);
                $first = (int) $m[1];
                for ($i = 0; $i < (int) $m[2]; $i++) {
                    if (! preg_match('/\G\s*(\d{10}) (\d{5}) ([nf])/', $this->bytes, $e, 0, $pos)) {
                        throw new PdfException('Damaged xref table');
                    }
                    $pos += strlen($e[0]);
                    $this->entries[$first + $i] ??= $e[3] === 'n' ? ['type' => 1, 'offset' => (int) $e[1], 'gen' => (int) $e[2]] : ['type' => 0];
                }
            }
            $at = strpos($this->bytes, 'trailer', $pos);
            if ($at === false) {
                throw new PdfException('No trailer');
            }
            $pos = $at + 7;
            $trailer = PdfSyntax::parse($this->bytes, $pos);

            return $trailer instanceof PdfDict ? $trailer : throw new PdfException('Damaged trailer');
        }

        ['value' => $dict, 'stream' => $raw] = $this->objectAt($offset);
        if (! $dict instanceof PdfDict || $dict->name('Type') !== 'XRef' || $raw === null) {
            throw new PdfException('Damaged xref stream');
        }
        $data = $this->decode($dict, $raw);
        $w = array_map('intval', (array) $dict->get('W'));
        $index = (array) ($dict->get('Index') ?? [0, (int) $dict->get('Size')]);
        $width = array_sum($w);
        $p = 0;
        for ($s = 0; $s + 1 < count($index); $s += 2) {
            for ($i = 0; $i < (int) $index[$s + 1]; $i++) {
                $fields = [];
                foreach ($w as $k => $n) {
                    $value = 0;
                    for ($b = 0; $b < $n; $b++) {
                        $value = ($value << 8) | ord($data[$p++] ?? "\0");
                    }
                    $fields[$k] = $n === 0 && $k === 0 ? 1 : $value;
                }
                $num = (int) $index[$s] + $i;
                $this->entries[$num] ??= match ($fields[0]) {
                    0 => ['type' => 0],
                    1 => ['type' => 1, 'offset' => $fields[1], 'gen' => $fields[2] ?? 0],
                    2 => ['type' => 2, 'stream' => $fields[1], 'index' => $fields[2] ?? 0],
                    default => ['type' => 0],
                };
            }
        }
        if ($width === 0) {
            throw new PdfException('Damaged xref stream');
        }

        return $dict;
    }

    /**
     * @return array{value: mixed, stream: string|null}
     */
    private function objectAt(int $offset): array
    {
        $pos = $offset;
        if (! preg_match('/\G\s*\d+\s+\d+\s+obj/', $this->bytes, $m, 0, $pos)) {
            throw new PdfException("No object at {$offset}");
        }
        $pos += strlen($m[0]);
        $value = PdfSyntax::parse($this->bytes, $pos);
        PdfSyntax::skip($this->bytes, $pos);
        if (! $value instanceof PdfDict || substr($this->bytes, $pos, 6) !== 'stream') {
            return ['value' => $value, 'stream' => null];
        }
        $pos += 6;
        if (($this->bytes[$pos] ?? '') === "\r") {
            $pos++;
        }
        if (($this->bytes[$pos] ?? '') === "\n") {
            $pos++;
        }
        $length = $this->resolve($value->get('Length'));
        if (! is_int($length) || preg_match('/^\s*endstream/', substr($this->bytes, $pos + $length, 30)) !== 1) {
            $end = strpos($this->bytes, 'endstream', $pos);
            $length = $end === false ? 0 : $end - $pos;
            $data = rtrim(substr($this->bytes, $pos, $length), "\r\n");

            return ['value' => $value, 'stream' => $data];
        }

        return ['value' => $value, 'stream' => substr($this->bytes, $pos, $length)];
    }

    /**
     * @return array<int, string>
     */
    private function objectStream(int $num): array
    {
        if (isset($this->objectStreams[$num])) {
            return $this->objectStreams[$num];
        }
        ['value' => $dict, 'stream' => $raw] = $this->object($num);
        if (! $dict instanceof PdfDict || $raw === null) {
            throw new PdfException("Object stream {$num} missing");
        }
        $data = $this->decode($dict, $raw);
        $count = (int) $dict->get('N');
        $first = (int) $dict->get('First');
        $header = preg_split('/\s+/', trim(substr($data, 0, $first))) ?: [];
        $objects = [];
        for ($i = 0; $i < $count; $i++) {
            $start = $first + (int) ($header[$i * 2 + 1] ?? 0);
            $end = $i + 1 < $count ? $first + (int) ($header[$i * 2 + 3] ?? 0) : strlen($data);
            $objects[$i] = substr($data, $start, $end - $start);
        }

        return $this->objectStreams[$num] = $objects;
    }
}
