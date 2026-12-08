<?php

namespace Tests\Unit;

use App\Domain\Shared\Aws\SignatureV4;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/** Checked against the worked examples in the Amazon S3 Signature Version 4 documentation. */
class SignatureV4Test extends TestCase
{
    private function signer(): SignatureV4
    {
        return new SignatureV4('AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1', 's3');
    }

    public function test_get_object_with_headers(): void
    {
        $headers = $this->signer()->headers('GET', 'https://examplebucket.s3.amazonaws.com/test.txt', ['Range' => 'bytes=0-9'], '', Carbon::parse('2013-05-24 00:00:00', 'UTC'));

        $this->assertSame(
            'AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request, SignedHeaders=host;range;x-amz-content-sha256;x-amz-date, Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41',
            $headers['authorization'],
        );
        $this->assertSame('e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855', $headers['x-amz-content-sha256']);
    }

    public function test_presigned_url(): void
    {
        $url = $this->signer()->presign('https://examplebucket.s3.amazonaws.com/test.txt', 86400, Carbon::parse('2013-05-24 00:00:00', 'UTC'));

        $this->assertStringStartsWith('https://examplebucket.s3.amazonaws.com/test.txt?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Credential=AKIAIOSFODNN7EXAMPLE%2F20130524%2Fus-east-1%2Fs3%2Faws4_request&X-Amz-Date=20130524T000000Z&X-Amz-Expires=86400', $url);
        $this->assertStringContainsString('X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404', $url);
    }
}
