<?php

namespace App\Domain\Verification;

use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Offers;
use App\Domain\Rental\RentalIdentity;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Trust\TrustSignals;
use App\Domain\Verification\Models\BuyerVerification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Who a buyer is. A buyer verifies once (through their bank, or a document check) and the result is
 * reused for every offer they make on SoldSolo for a year, recognised by a keyed hash of their mobile
 * or email. Offers held for ID are released once the buyer is verified.
 */
class BuyerIdentity
{
    public function __construct(
        private readonly ConnectIdClient $connectId,
        private readonly DocumentCheck $documents,
        private readonly IdCheckUsage $usage,
        private readonly Outbox $outbox,
    ) {}

    /**
     * @return array{mobile_hash: string|null, email_hash: string|null}
     */
    public static function keys(?Contact $contact): array
    {
        return self::keysFor($contact?->email, $contact?->mobile);
    }

    /**
     * The same keys from an email and mobile (renters have no contact record, Sprint 17.3).
     *
     * @return array{mobile_hash: string|null, email_hash: string|null}
     */
    public static function keysFor(?string $emailIn, ?string $mobileIn): array
    {
        $key = (string) config('app.key');
        $mobile = Phone::normalise($mobileIn);
        $email = $emailIn !== null ? mb_strtolower(trim($emailIn)) : null;

        return [
            'mobile_hash' => $mobile !== null ? hash_hmac('sha256', 'm:'.$mobile, $key) : null,
            'email_hash' => $email !== null && $email !== '' ? hash_hmac('sha256', 'e:'.$email, $key) : null,
        ];
    }

    /** The buyer's current verified ID, if any. */
    public static function current(?Contact $contact): ?BuyerVerification
    {
        return self::currentFor($contact?->email, $contact?->mobile);
    }

    /** A current verified ID for this email or mobile, if any (shared by buyers and renters). */
    public static function currentFor(?string $email, ?string $mobile): ?BuyerVerification
    {
        $keys = self::keysFor($email, $mobile);
        if ($keys['mobile_hash'] === null && $keys['email_hash'] === null) {
            return null;
        }

        return BuyerVerification::query()->where('status', 'verified')->where('expires_at', '>', now())
            ->where(fn ($q) => $q->when($keys['mobile_hash'] !== null, fn ($q) => $q->orWhere('mobile_hash', $keys['mobile_hash']))
                ->when($keys['email_hash'] !== null, fn ($q) => $q->orWhere('email_hash', $keys['email_hash'])))
            ->latest('verified_at')->first();
    }

    public static function verified(Offer $offer): bool
    {
        return self::current($offer->contact) !== null;
    }

    /**
     * Options for the buyer's offer page.
     *
     * @return array{verified: array{name: string, label: string}|null, banks: list<array{id: string, name: string, logo: string|null}>, document: bool}
     */
    public function options(Offer $offer): array
    {
        $current = self::current($offer->contact);

        return [
            'verified' => $current === null ? null : ['name' => $current->name(), 'label' => $current->label()],
            'banks' => $current === null && $this->connectId->configured() ? $this->safeBanks() : [],
            'document' => $current === null && $this->documents->available(),
        ];
    }

    /** Starts verification with the buyer's bank; returns the bank's page. */
    public function startBank(Offer $offer, string $bank): string
    {
        if (! $this->connectId->configured()) {
            throw ValidationException::withMessages(['bank' => 'Verifying with your bank is not available yet.']);
        }
        $session = ['state' => Str::random(40), 'nonce' => Str::random(40), 'verifier' => Str::random(64)];
        Cache::put('connectid:session:'.$session['state'], $session + ['offer' => $offer->id, 'bank' => $bank], now()->addMinutes(15));
        try {
            return $this->connectId->start($bank, $session);
        } catch (RuntimeException $e) {
            report($e);
            throw ValidationException::withMessages(['bank' => 'Your bank could not be reached. Please try again, or choose another way to verify.']);
        }
    }

    /** The bank sent the buyer back. Returns their offer. */
    public function finishBank(string $state, ?string $code, ?string $error): Offer
    {
        /** @var array{state: string, nonce: string, verifier: string, offer: int, bank: string}|null $session */
        $session = Cache::pull('connectid:session:'.$state);
        $offer = $session !== null ? Offer::query()->with(['contact', 'listing'])->whereKey($session['offer'])->first() : null;
        if ($session === null || $offer === null) {
            throw ValidationException::withMessages(['verification' => 'That verification link has expired. Please start again from your offer.']);
        }
        if ($error !== null || $code === null) {
            throw ValidationException::withMessages(['verification' => 'Verification was cancelled at your bank.']);
        }
        try {
            $claims = $this->connectId->finish($session['bank'], $code, $session);
        } catch (RuntimeException $e) {
            report($e);
            throw ValidationException::withMessages(['verification' => 'Your bank could not confirm your identity. Please try again.']);
        }
        $this->record($offer, 'connectid', true, $claims['given_name'], $claims['family_name'], $claims['birth_year'], $claims['bank'], $claims['txn']);

        return $offer;
    }

    /** Starts a document check; returns the provider's page. */
    public function startDocument(Offer $offer): string
    {
        if (! $this->documents->available()) {
            throw ValidationException::withMessages(['document' => 'Document checks are not available yet.']);
        }
        $reference = 'offer-'.$offer->id.'-'.Str::random(16);
        Cache::put('document-check:'.$reference, $offer->id, now()->addDay());

        return $this->documents->start($reference, Offers::link($offer));
    }

    /** Starts a document check for a renter (Sprint 17.3); returns the provider's page. */
    public function startRenterDocument(int $applicantId, string $returnUrl): string
    {
        if (! $this->documents->available()) {
            throw ValidationException::withMessages(['document' => 'ID checks are not available yet. You can still apply.']);
        }
        $reference = 'rental-'.$applicantId.'-'.Str::random(16);
        Cache::put('document-check:'.$reference, $applicantId, now()->addDay());

        return $this->documents->start($reference, $returnUrl);
    }

    /**
     * The provider's signed result.
     *
     * @param  array{reference: string, verified: bool, given_name: string|null, family_name: string|null, birth_year: int|null, provider_ref: string|null}  $result
     */
    public function documentResult(array $result): bool
    {
        if (str_starts_with($result['reference'], 'rental-')) {
            return app(RentalIdentity::class)->documentResult($result); // a renter's check (Sprint 17.3)
        }
        $offerId = Cache::pull('document-check:'.$result['reference']);
        $offer = is_int($offerId) ? Offer::query()->with(['contact', 'listing'])->whereKey($offerId)->first() : null;
        if ($offer === null) {
            return false;
        }
        $this->record($offer, 'document', $result['verified'], $result['given_name'], $result['family_name'], $result['birth_year'], 'Document check', $result['provider_ref']);

        return true;
    }

    /**
     * Do two names belong to the same person? The family names match and one first name appears
     * among the other's given names. Titles, initials, case and accents are ignored.
     */
    public static function namesMatch(?string $a, ?string $b): bool
    {
        $words = fn (?string $n) => array_values(array_filter(preg_split('/[^a-z]+/', Str::lower(Str::ascii((string) $n))) ?: [],
            fn (string $w) => strlen($w) > 1 && ! in_array($w, ['mr', 'mrs', 'ms', 'miss', 'mx', 'dr'], true)));
        $x = $words($a);
        $y = $words($b);
        if (count($x) < 2 || count($y) < 2 || end($x) !== end($y)) {
            return false;
        }

        return in_array($x[0], array_slice($y, 0, -1), true) || in_array($y[0], array_slice($x, 0, -1), true);
    }

    private function record(Offer $offer, string $method, bool $verified, ?string $given, ?string $family, ?int $birthYear, ?string $provider, ?string $ref): void
    {
        $listing = $offer->listing;
        $alreadyCharged = BuyerVerification::query()->where('status', 'verified')->where(fn ($q) => $q->where('mobile_hash', self::keys($offer->contact)['mobile_hash'])->orWhere('email_hash', self::keys($offer->contact)['email_hash']))->exists();
        BuyerVerification::query()->create([
            ...self::keys($offer->contact),
            'contact_id' => $offer->contact_id,
            'method' => $method,
            'status' => $verified ? 'verified' : 'failed',
            'given_name' => $given, 'family_name' => $family, 'birth_year' => $birthYear,
            'provider' => $provider, 'provider_ref' => $ref !== null ? hash('sha256', $ref) : null,
            'agency_id' => $listing?->seller_id === null ? $listing?->agency_id : null,
            'owner_user_id' => $listing?->seller_id,
            'listing_id' => $listing?->id,
            'verified_at' => $verified ? now() : null,
            'expires_at' => $verified ? now()->addMonths((int) config('verification.valid_months', 12)) : null,
        ]);
        if ($listing !== null && ! $alreadyCharged) {
            $this->usage->record($listing);
        }
        $this->outbox->record('offer', $offer->id, $verified ? 'offer.buyer_verified' : 'offer.buyer_verification_failed', ['listing_id' => $offer->listing_id, 'method' => $method], $offer->agency_id);
        if (! $verified) {
            app(TrustSignals::class)->idFailed($offer->contact?->email, $offer->contact?->mobile, $listing?->id); // Sprint 17.5
            throw ValidationException::withMessages(['verification' => 'We could not verify your ID. Please check your details and try again.']);
        }
        foreach (Offer::query()->with(['listing', 'contact', 'conversation', 'current'])->whereNotNull('held_for_id_at')->whereIn('status', Offer::OPEN)->get() as $held) {
            if (self::current($held->contact) !== null) {
                app(Offers::class)->release($held);
            }
        }
    }

    /**
     * @return list<array{id: string, name: string, logo: string|null}>
     */
    private function safeBanks(): array
    {
        try {
            return $this->connectId->banks();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }
}
