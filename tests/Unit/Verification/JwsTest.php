<?php

namespace Tests\Unit\Verification;

use App\Domain\Verification\Jwk;
use App\Domain\Verification\Jws;
use App\Domain\Verification\Pss;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class JwsTest extends TestCase
{
    private function rsa(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        return $pem;
    }

    public function test_ps256_signs_and_verifies_and_rejects_tampering(): void
    {
        $pem = $this->rsa();
        $jwks = ['keys' => [Jwk::fromPrivatePem($pem, 'k1')]];
        $token = Jws::sign(['sub' => 'bea', 'n' => 1], $pem, 'k1');
        $this->assertSame(['sub' => 'bea', 'n' => 1], Jws::verify($token, $jwks));
        $this->assertSame('PS256', json_decode(Jws::unb64(explode('.', $token)[0]), true)['alg']);

        [$h, , $sig] = explode('.', $token);
        $this->expectException(RuntimeException::class);
        Jws::verify($h.'.'.Jws::b64('{"sub":"eve","n":1}').'.'.$sig, $jwks);
    }

    public function test_pss_signatures_are_randomised_but_both_verify(): void
    {
        $pem = $this->rsa();
        $details = openssl_pkey_get_details(openssl_pkey_get_private($pem) ?: throw new RuntimeException('key'));
        $public = (string) ($details !== false ? $details['key'] : '');
        $a = Pss::sign('hello', $pem);
        $b = Pss::sign('hello', $pem);
        $this->assertNotSame($a, $b);
        $this->assertTrue(Pss::verify('hello', $a, $public));
        $this->assertTrue(Pss::verify('hello', $b, $public));
        $this->assertFalse(Pss::verify('hello!', $a, $public));
    }

    public function test_es256_and_rs256_tokens_from_banks_verify(): void
    {
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($ec, $ecPem);
        $this->assertSame(['x' => 'y'], Jws::verify(Jws::sign(['x' => 'y'], $ecPem, 'e1', 'ES256'), ['keys' => [Jwk::fromPrivatePem($ecPem, 'e1')]]));

        $pem = $this->rsa();
        $input = Jws::b64('{"alg":"RS256","kid":"r1"}').'.'.Jws::b64('{"ok":true}');
        openssl_sign($input, $sig, $pem, OPENSSL_ALGO_SHA256);
        $this->assertSame(['ok' => true], Jws::verify($input.'.'.Jws::b64($sig), ['keys' => [Jwk::fromPrivatePem($pem, 'r1', 'RS256')]]));

        $this->expectExceptionMessage('No key matches the token.');
        Jws::verify($input.'.'.Jws::b64($sig), ['keys' => [Jwk::fromPrivatePem($pem, 'other')]]);
    }
}
