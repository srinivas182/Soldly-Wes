<?php

namespace App\Domain\Rental;

use App\Domain\Rental\Models\RentalApplicant;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Trust\TrustSignals;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\Models\BuyerVerification;
use Illuminate\Support\Facades\Cache;

/**
 * A renter's ID check (Sprint 17.3), through the same document check buyers use. SoldSolo keeps only
 * the result and the name it matched, never the ID itself. A result is reused for 12 months, for
 * renting and for buying.
 */
class RentalIdentity
{
    /** @param  array{reference: string, verified: bool, given_name: string|null, family_name: string|null, birth_year: int|null, provider_ref: string|null}  $result */
    public function documentResult(array $result): bool
    {
        $id = Cache::pull('document-check:'.$result['reference']);
        $applicant = is_int($id) ? RentalApplicant::query()->find($id) : null;
        if ($applicant === null) {
            return false;
        }
        $matches = BuyerIdentity::namesMatch(trim($result['given_name'].' '.$result['family_name']), $applicant->name);
        $verified = $result['verified'] && $matches;
        $verification = BuyerVerification::query()->create([
            ...BuyerIdentity::keysFor($applicant->email, $applicant->mobile),
            'method' => 'document', 'status' => $verified ? 'verified' : 'failed',
            'given_name' => $result['given_name'], 'family_name' => $result['family_name'], 'birth_year' => $result['birth_year'],
            'provider' => 'Document check', 'provider_ref' => $result['provider_ref'] !== null ? hash('sha256', $result['provider_ref']) : null,
            'verified_at' => $verified ? now() : null, 'expires_at' => $verified ? now()->addMonths((int) config('verification.valid_months', 12)) : null,
        ]);
        if ($verified) {
            $applicant->forceFill(['buyer_verification_id' => $verification->id])->save();
        } else {
            app(TrustSignals::class)->idFailed($applicant->email, $applicant->mobile, null); // Sprint 17.5
        }
        app(AuditLogger::class)->log($verified ? 'rental.id_verified' : 'rental.id_failed', null, [], ['applicant' => $applicant->id, 'name_matched' => $matches]);

        return true;
    }
}
