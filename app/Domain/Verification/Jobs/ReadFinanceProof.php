<?php

namespace App\Domain\Verification\Jobs;

use App\Domain\Verification\FinanceProofs;
use App\Domain\Verification\Models\FinanceProof;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Reads an uploaded pre-approval letter or proof of funds for the badge. */
class ReadFinanceProof implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public readonly int $proofId) {}

    public function handle(FinanceProofs $proofs): void
    {
        $proof = FinanceProof::query()->with(['offer.contact', 'offer.current'])->find($this->proofId);
        if ($proof !== null && $proof->status === 'reading') {
            $proofs->read($proof);
        }
    }
}
