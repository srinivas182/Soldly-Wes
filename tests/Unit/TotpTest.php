<?php

namespace Tests\Unit;

use App\Domain\Identity\TwoFactor\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    /** RFC 6238 SHA-1 test secret: ASCII "12345678901234567890". */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_codes_match_the_rfc_6238_test_vectors(): void
    {
        $totp = new Totp;

        // RFC 6238 gives 8-digit codes; the last 6 digits are the 6-digit code.
        $this->assertSame('287082', $totp->codeAt(self::RFC_SECRET, 59));
        $this->assertSame('081804', $totp->codeAt(self::RFC_SECRET, 1111111109));
        $this->assertSame('050471', $totp->codeAt(self::RFC_SECRET, 1111111111));
        $this->assertSame('005924', $totp->codeAt(self::RFC_SECRET, 1234567890));
        $this->assertSame('279037', $totp->codeAt(self::RFC_SECRET, 2000000000));
    }

    public function test_base32_round_trip(): void
    {
        $totp = new Totp;

        $this->assertSame(self::RFC_SECRET, $totp->base32Encode('12345678901234567890'));
        $this->assertSame('12345678901234567890', $totp->base32Decode(self::RFC_SECRET));
    }

    public function test_verify_accepts_one_step_either_side_only(): void
    {
        $totp = new Totp;
        $now = 1111111109;
        $previous = $totp->codeAt(self::RFC_SECRET, $now - 30);
        $old = $totp->codeAt(self::RFC_SECRET, $now - 90);

        $this->assertSame($totp->stepAt($now), $totp->verify(self::RFC_SECRET, '081804', $now));
        $this->assertSame($totp->stepAt($now) - 1, $totp->verify(self::RFC_SECRET, $previous, $now));
        $this->assertNull($totp->verify(self::RFC_SECRET, $old, $now));
    }

    public function test_verify_refuses_codes_already_used(): void
    {
        $totp = new Totp;
        $now = 1111111109;
        $step = $totp->stepAt($now);

        $this->assertNull($totp->verify(self::RFC_SECRET, '081804', $now, afterStep: $step));
    }

    public function test_verify_rejects_malformed_codes(): void
    {
        $totp = new Totp;

        $this->assertNull($totp->verify(self::RFC_SECRET, 'abcdef', 59));
        $this->assertNull($totp->verify(self::RFC_SECRET, '12345', 59));
        $this->assertSame($totp->stepAt(59), $totp->verify(self::RFC_SECRET, '287 082', 59));
    }

    public function test_new_secrets_are_random_160_bit_base32(): void
    {
        $totp = new Totp;
        $a = $totp->generateSecret();
        $b = $totp->generateSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $a);
        $this->assertNotSame($a, $b);
        $this->assertSame(20, strlen($totp->base32Decode($a)));
    }

    public function test_provisioning_uri_for_authenticator_apps(): void
    {
        $uri = (new Totp)->provisioningUri('JBSWY3DPEHPK3PXP', 'wes@example.com', 'SoldSolo');

        $this->assertStringStartsWith('otpauth://totp/SoldSolo:wes%40example.com?', $uri);
        $this->assertStringContainsString('secret=JBSWY3DPEHPK3PXP', $uri);
        $this->assertStringContainsString('issuer=SoldSolo', $uri);
    }
}
