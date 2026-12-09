<?php

namespace Tests\Unit\Vault;

use App\Domain\Vault\ClamdScanner;
use App\Domain\Vault\InfectedFile;
use App\Domain\Vault\Vault;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ClamdScannerTest extends TestCase
{
    public function test_it_reads_the_daemons_verdict(): void
    {
        $this->assertSame('clean', ClamdScanner::verdict('stream: OK'));

        try {
            ClamdScanner::verdict('stream: Eicar-Test-Signature FOUND');
            $this->fail('An infected file must throw.');
        } catch (InfectedFile $e) {
            $this->assertSame('Eicar-Test-Signature', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        ClamdScanner::verdict('INSTREAM size limit exceeded. ERROR');
    }

    public function test_the_vault_knows_documents_by_their_first_bytes(): void
    {
        $this->assertSame('application/pdf', Vault::sniff("%PDF-1.7\n"));
        $this->assertSame('image/png', Vault::sniff("\x89PNG\r\n"));
        $this->assertSame('image/jpeg', Vault::sniff("\xFF\xD8\xFF\xE0"));
        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', Vault::sniff("PK\x03\x04....[Content_Types].xml word/document.xml"));
        $this->assertNull(Vault::sniff("PK\x03\x04 a zip of something else"));
        $this->assertNull(Vault::sniff('MZ an executable'));
    }
}
