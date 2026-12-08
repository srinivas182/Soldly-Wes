<?php

namespace App\Domain\Shared\Consent;

use Illuminate\Http\Request;

/**
 * Stores consents with the exact wording shown. Wording lives in config/consent.php; change
 * the version whenever the wording changes.
 */
class ConsentRecorder
{
    public function record(string $purpose, string $source, ?Request $request = null, ?int $userId = null, ?string $email = null): Consent
    {
        /** @var array{version: string, text: string} $wording */
        $wording = config("consent.{$purpose}");

        return Consent::query()->create([
            'user_id' => $userId,
            'email' => $email !== null ? mb_strtolower($email) : null,
            'purpose' => $purpose,
            'wording_version' => $wording['version'],
            'wording' => $wording['text'],
            'source' => $source,
            'ip_address' => $request?->ip(),
            'given_at' => now(),
        ]);
    }

    public function withdraw(string $purpose, ?int $userId = null, ?string $email = null): int
    {
        return Consent::query()
            ->where('purpose', $purpose)
            ->whereNull('withdrawn_at')
            ->where(function ($q) use ($userId, $email): void {
                if ($userId !== null) {
                    $q->orWhere('user_id', $userId);
                }
                if ($email !== null) {
                    $q->orWhere('email', mb_strtolower($email));
                }
            })
            ->update(['withdrawn_at' => now()]);
    }
}
