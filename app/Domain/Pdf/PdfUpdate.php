<?php

namespace App\Domain\Pdf;

/**
 * Adds to a PDF with an incremental update: new and changed objects, a new cross-reference
 * section and trailer appended after the original bytes, which stay exactly as they were. So
 * the original's SHA-256 still matches the first bytes of the updated file.
 */
final class PdfUpdate
{
    /** @var array<int, array{value: mixed, stream: string|null}> */
    private array $objects = [];

    private int $next;

    /** @var array<int, PdfDict> objects changed in this update, read back before they are written */
    private array $pending = [];

    public function __construct(private readonly PdfReader $reader)
    {
        if ($reader->encrypted()) {
            throw new PdfException('This PDF is password protected, so it can\'t be changed.');
        }
        $this->next = $reader->size();
    }

    public function reader(): PdfReader
    {
        return $this->reader;
    }

    /** Add a new object; returns its reference. */
    public function add(mixed $value, ?string $stream = null): PdfRef
    {
        $num = $this->next++;
        $this->objects[$num] = ['value' => $value, 'stream' => $stream];

        return new PdfRef($num);
    }

    /** Reserve an object number now and fill it in later with set(). */
    public function reserve(): PdfRef
    {
        return $this->add(null);
    }

    /** Replace (or fill in) an object. */
    public function set(int $num, mixed $value, ?string $stream = null): void
    {
        $this->objects[$num] = ['value' => $value, 'stream' => $stream];
    }

    /** A stream object, compressed. */
    public function addStream(string $data, ?PdfDict $dict = null, bool $compress = true): PdfRef
    {
        $dict ??= new PdfDict;
        if ($compress) {
            $data = (string) gzcompress($data, 6);
            $dict->set('Filter', new PdfName('FlateDecode'));
        }

        return $this->add($dict, $data);
    }

    /**
     * Add a page at the end of the document. $resources and $content are the page's resources and
     * drawing operators; $size is [width, height] in points.
     *
     * @param  array{0: float, 1: float}  $size
     */
    public function appendPage(PdfDict $resources, string $content, array $size = [595.28, 841.89]): PdfRef
    {
        $root = $this->reader->root();
        $pagesRef = $root->get('Pages');
        if (! $pagesRef instanceof PdfRef) {
            throw new PdfException('No page tree');
        }
        $pages = $this->pending[$pagesRef->num] ?? $this->reader->resolve($pagesRef);
        if (! $pages instanceof PdfDict) {
            throw new PdfException('No page tree');
        }
        $pages = new PdfDict($pages->items);
        $contents = $this->addStream($content);
        $page = $this->add(new PdfDict([
            'Type' => new PdfName('Page'),
            'Parent' => $pagesRef,
            'MediaBox' => [0, 0, $size[0], $size[1]],
            'Resources' => $resources,
            'Contents' => $contents,
        ]));
        $kids = $this->reader->resolve($pages->get('Kids'));
        $pages->set('Kids', [...(is_array($kids) ? $kids : []), $page]);
        $pages->set('Count', (int) $this->reader->resolve($pages->get('Count')) + 1);
        $this->pending[$pagesRef->num] = $pages;
        $this->set($pagesRef->num, $pages);

        return $page;
    }

    /** The updated PDF: the original bytes, then the new objects, xref and trailer. */
    public function output(): string
    {
        $out = $this->reader->bytes;
        if (! str_ends_with($out, "\n")) {
            $out .= "\n";
        }
        $offsets = [];
        ksort($this->objects);
        foreach ($this->objects as $num => $object) {
            $offsets[$num] = strlen($out);
            $value = $object['value'];
            if ($object['stream'] !== null && $value instanceof PdfDict) {
                $value->set('Length', strlen($object['stream']));
                $out .= "{$num} 0 obj\n".PdfSyntax::write($value)."\nstream\n".$object['stream']."\nendstream\nendobj\n";
            } else {
                $out .= "{$num} 0 obj\n".PdfSyntax::write($value)."\nendobj\n";
            }
        }

        $trailer = new PdfDict;
        foreach (['Root', 'Info', 'ID'] as $key) {
            if ($this->reader->trailer()->has($key)) {
                $trailer->set($key, $this->reader->trailer()->get($key));
            }
        }
        $trailer->set('Prev', $this->reader->startxref());

        $xref = strlen($out);
        if ($this->reader->usesXrefStream()) {
            $self = $this->next++;
            $offsets[$self] = $xref;
            $index = [];
            $rows = '';
            foreach ($this->runs(array_keys($offsets)) as [$first, $count]) {
                $index[] = $first;
                $index[] = $count;
                for ($n = $first; $n < $first + $count; $n++) {
                    $rows .= "\x01".pack('N', $offsets[$n])."\x00";
                }
            }
            $trailer->set('Type', new PdfName('XRef'))->set('Size', $this->next)->set('W', [1, 4, 1])->set('Index', $index)->set('Length', strlen($rows));

            return $out."{$self} 0 obj\n".PdfSyntax::write($trailer)."\nstream\n".$rows."\nendstream\nendobj\nstartxref\n{$xref}\n%%EOF\n";
        }

        $out .= "xref\n";
        foreach ($this->runs(array_keys($offsets)) as [$first, $count]) {
            $out .= "{$first} {$count}\n";
            for ($n = $first; $n < $first + $count; $n++) {
                $out .= sprintf("%010d 00000 n \n", $offsets[$n]);
            }
        }
        $trailer->set('Size', $this->next);

        return $out."trailer\n".PdfSyntax::write($trailer)."\nstartxref\n{$xref}\n%%EOF\n";
    }

    /**
     * Group object numbers into consecutive runs for the xref section.
     *
     * @param  list<int>  $nums
     * @return list<array{0: int, 1: int}>
     */
    private function runs(array $nums): array
    {
        sort($nums);
        $runs = [];
        $first = null;
        $count = 0;
        foreach ($nums as $n) {
            if ($first !== null && $first + $count === $n) {
                $count++;

                continue;
            }
            if ($first !== null) {
                $runs[] = [$first, $count];
            }
            $first = $n;
            $count = 1;
        }
        if ($first !== null) {
            $runs[] = [$first, $count];
        }

        return $runs;
    }
}
