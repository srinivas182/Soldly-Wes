<?php

namespace Tests\Unit\Move;

use App\Domain\Agency\Move\Import\Csv;
use App\Domain\Agency\Move\Import\Values;
use App\Domain\Agency\Move\Import\VcardReader;
use PHPUnit\Framework\TestCase;

/** Sprint 34.2: the readers never guess. */
class ImportValuesTest extends TestCase
{
    public function test_dates_read_the_way_the_file_writes_them(): void
    {
        $this->assertSame('2026-02-03', Values::date('3/2/2026')?->toDateString());
        $this->assertSame('2026-03-02', Values::date('3/2/2026', 'mdy')?->toDateString());
        $this->assertSame('2026-12-14', Values::date('2026-12-14')?->toDateString());
        $this->assertSame('2024-01-01', Values::date('45292')?->toDateString()); // a spreadsheet's day number
        $this->assertSame('14:30', Values::date('14/12/2026 2:30 pm')?->format('H:i'));
        $this->assertNull(Values::date('31/2/2026'));
        $this->assertNull(Values::date('soon'));
    }

    public function test_the_date_order_is_only_known_when_a_value_proves_it(): void
    {
        $this->assertSame('dmy', Values::dateOrder(['3/2/2026', '25/12/2026']));
        $this->assertSame('mdy', Values::dateOrder(['3/2/2026', '12/25/2026']));
        $this->assertNull(Values::dateOrder(['3/2/2026', '4/5/2026']));
        $this->assertNull(Values::dateOrder(['25/12/2026', '12/25/2026'])); // both ways in one file: ask
        $this->assertSame('none', Values::dateOrder(['2026-12-14']));
    }

    public function test_amounts(): void
    {
        $this->assertSame(1250000, Values::money('$1,250,000'));
        $this->assertSame(650000, Values::money('650k'));
        $this->assertSame(1250000, Values::money('1.25m'));
        $this->assertNull(Values::money('Contact agent'));
    }

    public function test_hints_describe_a_column_without_its_values(): void
    {
        $this->assertSame('email addresses', Values::hint(['a@example.com', 'b@example.com']));
        $this->assertSame('mobile numbers', Values::hint(['0412 345 678', '+61 413 000 111']));
        $this->assertSame('empty', Values::hint(['', '']));
    }

    public function test_rows_that_do_not_line_up_are_found(): void
    {
        [$headers, $rows] = Csv::read("A,B,C\n1,2,3\n1,2,3,4\n1,2,3,,\n1,2\n\n");
        $this->assertSame([3, 5], Csv::misshapen($headers, $rows));
    }

    public function test_contact_cards(): void
    {
        [$headers, $rows] = Csv::read(VcardReader::toCsv("BEGIN:VCARD\nN:Citizen;Jane;;;\nEMAIL;TYPE=WORK:jane@example.com\nTEL;TYPE=HOME:03 5222 1234\nTEL;TYPE=CELL:0412 345 678\nEND:VCARD\n"));
        $this->assertSame(['Name', 'Email', 'Mobile', 'Home phone', 'Address', 'Notes'], $headers);
        $this->assertSame(['Jane Citizen', 'jane@example.com', '0412 345 678', '03 5222 1234', '', ''], $rows[0]);
    }
}
