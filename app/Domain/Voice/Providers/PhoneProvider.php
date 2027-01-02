<?php

namespace App\Domain\Voice\Providers;

use Illuminate\Http\Request;

/** Sprint 73.1: who supplies private sellers' numbers: Twilio or Plivo. HQ chooses; Wes decides which one is on. */
interface PhoneProvider
{
    /** twilio or plivo */
    public function key(): string;

    public function name(): string;

    public function configured(): bool;

    /** The one number all private listings can share, with a code. */
    public function sharedNumber(): ?string;

    /**
     * An Australian mobile number of the listing's own, with its calls and texts coming to SoldSolo.
     *
     * @return array{sid: string, number: string}
     */
    public function buyNumber(): array;

    public function releaseNumber(string $sid): void;

    /** @return string the provider's message id */
    public function sendText(string $to, string $from, string $body): string;

    public function validSignature(Request $request): bool;

    /** The seller's part of a call put through, in seconds, from the request after the Dial. */
    public function dialSeconds(Request $request): int;

    /** @return array{sid: string, from: string, to: string, digits: string, speech: string, dial_status: string, call_status: string, call_seconds: int} */
    public function call(Request $request): array;

    /** @return array{id: string, from: string, to: string, body: string} */
    public function text(Request $request): array;

    /**
     * What HQ's Test shows: each check with whether it passed.
     *
     * @return list<array{label: string, ok: bool, detail: string}>
     */
    public function check(): array;
}
