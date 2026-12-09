<?php

namespace App\Domain\Verification;

use Illuminate\Http\Request;

/**
 * The fallback when a buyer's bank isn't on ConnectID: a driver licence or passport checked
 * against the government Document Verification Service by a provider's hosted page. The provider
 * is still being chosen on price (Sprint 7 decision 4); its API is mapped in one driver.
 */
interface DocumentCheck
{
    public function available(): bool;

    /** Starts a check and returns the provider's page to send the buyer to. */
    public function start(string $reference, string $returnUrl): string;

    /**
     * Reads a signed result from the provider's webhook. Null when the signature is wrong.
     *
     * @return array{reference: string, verified: bool, given_name: string|null, family_name: string|null, birth_year: int|null, provider_ref: string|null}|null
     */
    public function result(Request $request): ?array;
}
