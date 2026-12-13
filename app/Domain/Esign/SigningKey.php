<?php

namespace App\Domain\Esign;

use App\Support\Brand;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use RuntimeException;

/**
 * SoldSolo's document-signing certificate and key, from config. Falls back to a self-signed pair kept
 * in storage, so development and tests can seal documents too.
 */
class SigningKey
{
    private const LOCAL = 'esign/self-signed.json';

    /**
     * @return array{certificate: OpenSSLCertificate, key: OpenSSLAsymmetricKey, chain: string|null, trusted: bool}
     */
    public function load(): array
    {
        $cert = self::pem(config('esign.certificate'));
        $key = self::pem(config('esign.private_key'));
        if ($cert !== null && $key !== null) {
            $certificate = openssl_x509_read($cert);
            $private = openssl_pkey_get_private($key, (string) config('esign.key_password'));
            if ($certificate === false || $private === false) {
                throw new RuntimeException('The e-signing certificate or key in config could not be read.');
            }

            return ['certificate' => $certificate, 'key' => $private, 'chain' => self::pem(config('esign.chain')), 'trusted' => true];
        }

        return $this->selfSigned();
    }

    /**
     * @return array{certificate: OpenSSLCertificate, key: OpenSSLAsymmetricKey, chain: null, trusted: false}
     */
    private function selfSigned(): array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(self::LOCAL)) {
            Log::warning('E-signing is using a self-signed certificate. Set ESIGN_CERTIFICATE and ESIGN_PRIVATE_KEY in production.');
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            if ($key === false) {
                throw new RuntimeException('Could not make a signing key.');
            }
            $csr = openssl_csr_new(['commonName' => Brand::name().' document seal (not trusted)', 'organizationName' => Brand::name(), 'countryName' => 'AU'], $key, ['digest_alg' => 'sha256']);
            $cert = $csr === false || $csr === true ? false : openssl_csr_sign($csr, null, $key, 3650, ['digest_alg' => 'sha256']);
            if ($cert === false) {
                throw new RuntimeException('Could not make a signing certificate.');
            }
            openssl_x509_export($cert, $certPem);
            openssl_pkey_export($key, $keyPem);
            $disk->put(self::LOCAL, (string) json_encode(['certificate' => $certPem, 'key' => $keyPem]));
        }
        /** @var array{certificate: string, key: string} $saved */
        $saved = json_decode((string) $disk->get(self::LOCAL), true);
        $certificate = openssl_x509_read($saved['certificate']);
        $private = openssl_pkey_get_private($saved['key']);
        if ($certificate === false || $private === false) {
            throw new RuntimeException('The self-signed e-signing certificate could not be read.');
        }

        return ['certificate' => $certificate, 'key' => $private, 'chain' => null, 'trusted' => false];
    }

    private static function pem(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        $value = trim($value);

        return str_contains($value, '-----BEGIN') ? $value : (base64_decode($value, true) ?: null);
    }
}
