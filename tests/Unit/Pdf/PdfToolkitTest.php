<?php

namespace Tests\Unit\Pdf;

use App\Domain\Billing\Invoices\SimplePdf;
use App\Domain\Pdf\PdfDict;
use App\Domain\Pdf\PdfException;
use App\Domain\Pdf\PdfName;
use App\Domain\Pdf\PdfReader;
use App\Domain\Pdf\PdfRef;
use App\Domain\Pdf\PdfStamper;
use App\Domain\Pdf\PdfString;
use App\Domain\Pdf\PdfSyntax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PdfToolkitTest extends TestCase
{
    public function test_values_parse_and_write_back(): void
    {
        $pos = 0;
        $value = PdfSyntax::parse('<< /Type /Page /Kids [3 0 R 4 0 R] /MediaBox [0 0 595.5 842] /T (A \\(b\\) c) /H <414243> /N#20x true /Z null >>', $pos);

        $this->assertInstanceOf(PdfDict::class, $value);
        $this->assertSame('Page', $value->name('Type'));
        $this->assertEquals([new PdfRef(3), new PdfRef(4)], $value->get('Kids'));
        $this->assertSame([0, 0, 595.5, 842], $value->get('MediaBox'));
        $this->assertSame('A (b) c', $value->get('T')->bytes);
        $this->assertSame('ABC', $value->get('H')->bytes);
        $this->assertTrue($value->get('N x'));
        $this->assertNull($value->get('Z'));

        $written = PdfSyntax::write($value);
        $this->assertSame('<< /Type /Page /Kids [3 0 R 4 0 R] /MediaBox [0 0 595.5 842] /T (A \\(b\\) c) /H <414243> /N#20x true /Z null >>', $written);
        $this->assertSame('(caf)', PdfSyntax::write(new PdfString('caf')));
        $this->assertSame('<e9>', PdfSyntax::write(new PdfString("\xE9")));
        $this->assertSame('/A#2FB', PdfSyntax::write(new PdfName('A/B')));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function fixtures(): array
    {
        return ['classic xref table' => ['classic'], 'xref and object streams' => ['object-streams']];
    }

    #[DataProvider('fixtures')]
    public function test_it_reads_pages_from_both_kinds_of_pdf_and_stamps_them(string $fixture): void
    {
        $pdf = (string) file_get_contents(__DIR__.'/../../fixtures/pdf/'.$fixture.'.pdf');
        $reader = new PdfReader($pdf);
        $this->assertCount(3, $reader->pages());
        $this->assertSame($fixture === 'object-streams', $reader->usesXrefStream());

        $stamped = (new PdfStamper)->stamp($pdf, 'Copy for Bea (Buyer), 9 Dec 2026');
        $this->assertStringStartsWith($pdf, $stamped);

        $again = new PdfReader($stamped);
        $pages = $again->pages();
        $this->assertCount(3, $pages);
        $contents = $pages[0][1]->get('Contents');
        $this->assertIsArray($contents);
        $last = end($contents);
        $this->assertInstanceOf(PdfRef::class, $last);
        ['value' => $dict, 'stream' => $raw] = $again->object($last->num);
        $this->assertInstanceOf(PdfDict::class, $dict);
        $this->assertStringContainsString('(Copy for Bea \\(Buyer\\), 9 Dec 2026) Tj', $again->decode($dict, (string) $raw));
        $font = $again->resolve($pages[2][1]->get('Resources'))->get('Font');
        $this->assertInstanceOf(PdfDict::class, $font);
        $this->assertTrue($font->has('SoldlyStamp'));

        // Stamping twice still reads.
        $this->assertCount(3, (new PdfReader((new PdfStamper)->stamp($stamped, 'second')))->pages());
    }

    public function test_it_stamps_soldlys_own_pdfs_and_refuses_what_it_cannot_read(): void
    {
        $invoice = (new SimplePdf)->text(50, 50, 'Invoice')->output();
        $this->assertCount(1, (new PdfReader((new PdfStamper)->stamp($invoice, 'Copy')))->pages());

        $this->expectException(PdfException::class);
        new PdfReader('not a pdf');
    }

    public function test_png_predictors_are_undone(): void
    {
        // Two rows of 3 columns: "None" then "Up" (each byte adds the one above).
        $this->assertSame("\x01\x02\x03\x02\x04\x06", PdfReader::unpredict("\x00\x01\x02\x03\x02\x01\x02\x03", 3));
    }
}
