<?php

namespace App\Domain\Verification;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A hosted document check: SoldSolo creates a session, the buyer photographs their licence or passport
 * on the provider's page (SoldSolo never sees the images), and the provider posts the result back,
 * signed with a shared secret. The request and result fields are mapped here so that the chosen
 * provider (GBG greenID, IDVerse or another DVS-connected service) only needs its endpoint, key
 * and secret, or small changes to this one class. See docs/integrations/buyer-verification.md.
 */
class HostedDocumentCheck implements DocumentCheck
{
    public function available(): bool
    {
        return (bool) config('verification.document.base_url') && (bool) config('verification.document.api_key') && (bool) config('verification.document.webhook_secret');
    }

    public function start(string $reference, string $returnUrl): string
    {
        $response = Http::withToken((string) config('verification.document.api_key'))->acceptJson()->timeout(20)
            ->post(rtrim((string) config('verification.document.base_url'), '/').'/sessions', [
                'reference' => $reference,
                'documents' => ['driver_licence', 'passport'],
                'country' => 'AU',
                'return_url' => $returnUrl,
                'callback_url' => url('/webhooks/verification/document'),
                'retain_images' => false,
            ]);
        $url = $response->json('url');
        if (! $response->successful() || ! is_string($url)) {
            throw new RuntimeException('The document check could not start ('.$response->status().').');
        }

        return $url;
    }

    public function result(Request $request): ?array
    {
        $body = $request->getContent();
        $expected = hash_hmac('sha256', $body, (string) config('verification.document.webhook_secret'));
        if (! hash_equals($expected, (string) $request->header('X-Signature'))) {
            return null;
        }
        $data = (array) json_decode($body, true);
        $dob = is_string($data['date_of_birth'] ?? null) ? $data['date_of_birth'] : null;

        return [
            'reference' => (string) ($data['reference'] ?? ''),
            'verified' => ($data['result'] ?? null) === 'verified',
            'given_name' => is_string($data['given_name'] ?? null) ? $data['given_name'] : null,
            'family_name' => is_string($data['family_name'] ?? null) ? $data['family_name'] : null,
            'birth_year' => $dob !== null && preg_match('/^(\d{4})/', $dob, $m) === 1 ? (int) $m[1] : null,
            'provider_ref' => is_string($data['id'] ?? null) ? $data['id'] : null,
        ];
    }
}
