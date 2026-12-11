<?php

namespace App\Domain\Buyer;

use App\Domain\Buyer\Models\BuyerProfile;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Listing\Models\Listing;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\Models\BuyerVerification;
use App\Domain\Verification\Models\FinanceProof;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The buyer's ready-to-buy profile and privacy controls: a verified mobile, their conveyancer,
 * whether sellers may send them matching homes, stopping every email, downloading their data and
 * deleting their account.
 */
class BuyerProfiles
{
    public function __construct(private readonly MobileVerification $mobiles, private readonly BuyerHistory $history) {}

    public function for(User $user): BuyerProfile
    {
        return BuyerProfile::query()->firstOrCreate(['user_id' => $user->id], ['open_to_contact' => false]);
    }

    /**
     * @param  array{conveyancer_name?: string|null, conveyancer_email?: string|null, open_to_contact?: bool}  $data
     */
    public function update(User $user, array $data): BuyerProfile
    {
        $profile = $this->for($user);
        $profile->fill(array_intersect_key($data, array_flip(['conveyancer_name', 'conveyancer_email', 'open_to_contact'])))->save();

        return $profile;
    }

    /** Sends a code to the mobile the buyer wants to add; returns 'sms' or 'email'. */
    public function sendMobileCode(User $user, string $phone): string
    {
        return $this->mobiles->send($phone, $user->email);
    }

    public function verifyMobile(User $user, string $phone, string $code): BuyerProfile
    {
        if (! $this->mobiles->check($phone, $code)) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $profile = $this->for($user);
        $profile->forceFill(['mobile' => Phone::normalise($phone), 'mobile_verified_at' => now()])->save();
        $this->history->claim($user);

        return $profile;
    }

    /** "Stop all emails": every alert stops, and nothing is sent until the buyer turns emails back on. */
    public function stopEmails(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->for($user)->forceFill(['emails_stopped_at' => now(), 'open_to_contact' => false])->save();
            BuyerSearch::query()->where('user_id', $user->id)->whereNull('stopped_at')->get()
                ->each(fn (BuyerSearch $search) => $search->forceFill(['stopped_at' => now()])->save());
        });
    }

    public function resumeEmails(User $user): void
    {
        $this->for($user)->forceFill(['emails_stopped_at' => null])->save();
    }

    /**
     * The badges a seller would see on this buyer's offers, worked out from the same keyed hashes
     * Sprint 7 uses.
     *
     * @return array{id: array{label: string, until: string|null}|null, finance: string|null}
     */
    public function badges(User $user): array
    {
        $profile = $this->for($user);
        $keys = $this->keys($user, $profile);
        if ($keys['mobile_hash'] === null && $keys['email_hash'] === null) {
            return ['id' => null, 'finance' => null];
        }
        $match = fn ($q) => $q->where(fn ($q) => $q->when($keys['mobile_hash'] !== null, fn ($q) => $q->orWhere('mobile_hash', $keys['mobile_hash']))
            ->when($keys['email_hash'] !== null, fn ($q) => $q->orWhere('email_hash', $keys['email_hash'])));

        $id = $match(BuyerVerification::query()->where('status', 'verified')->where('expires_at', '>', now()))->latest('verified_at')->first();
        $proof = $match(FinanceProof::query()->where('status', 'read'))->latest('id')->get()->first(fn (FinanceProof $p) => $p->current());

        return [
            'id' => $id === null ? null : ['label' => $id->label(), 'until' => $id->expires_at?->setTimezone('Australia/Sydney')->format('j F Y')],
            'finance' => $proof?->badge(null),
        ];
    }

    /** When the buyer's current pre-approval expires, if they have one. */
    public function financeExpiry(User $user): ?Carbon
    {
        $keys = $this->keys($user, $this->for($user));
        if ($keys['mobile_hash'] === null && $keys['email_hash'] === null) {
            return null;
        }
        $proof = FinanceProof::query()->where('status', 'read')->where('kind', 'preapproval')->whereNotNull('expires_on')
            ->where(fn ($q) => $q->when($keys['mobile_hash'] !== null, fn ($q) => $q->orWhere('mobile_hash', $keys['mobile_hash']))
                ->when($keys['email_hash'] !== null, fn ($q) => $q->orWhere('email_hash', $keys['email_hash'])))
            ->latest('id')->get()->first(fn (FinanceProof $p) => $p->current());

        return $proof?->expires_on;
    }

    /**
     * @return array{mobile_hash: string|null, email_hash: string|null}
     */
    private function keys(User $user, BuyerProfile $profile): array
    {
        $contact = new Contact;
        $contact->email = $user->hasVerifiedEmail() ? $user->email : null;
        $contact->mobile = $profile->verifiedMobile();

        return BuyerIdentity::keys($contact);
    }

    /**
     * Everything SoldSolo holds that the buyer gave as a buyer, for "Download my data".
     *
     * @return array<string, mixed>
     */
    public function export(User $user): array
    {
        $profile = $this->for($user);
        $this->history->claim($user);

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => ['name' => $user->name, 'email' => $user->email, 'email_verified_at' => $user->email_verified_at?->toIso8601String(), 'created_at' => $user->created_at?->toIso8601String()],
            'profile' => [
                'mobile' => $profile->mobile,
                'mobile_verified_at' => $profile->mobile_verified_at?->toIso8601String(),
                'conveyancer_name' => $profile->conveyancer_name,
                'conveyancer_email' => $profile->conveyancer_email,
                'open_to_contact' => $profile->open_to_contact,
                'emails_stopped_at' => $profile->emails_stopped_at?->toIso8601String(),
            ],
            'searches' => BuyerSearch::query()->where('user_id', $user->id)->with('suburbs')->get()->map(fn (BuyerSearch $s) => [
                'suburbs' => $s->suburbs->map(fn ($suburb) => $suburb->label())->values(),
                'property_types' => $s->property_types,
                'min_price' => $s->min_price,
                'max_price' => $s->max_price,
                'min_bedrooms' => $s->min_bedrooms,
                'frequency' => $s->frequency,
                'confirmed_at' => $s->confirmed_at?->toIso8601String(),
                'stopped_at' => $s->stopped_at?->toIso8601String(),
            ])->values(),
            'offers' => $this->history->offers($user)->map(fn ($o) => [
                'property' => $o->listing instanceof Listing ? $o->listing->displayAddress() : null,
                'status' => $o->statusLabel(),
                'price' => $o->current?->price_cents !== null ? intdiv((int) $o->current->price_cents, 100) : null,
                'made_at' => $o->created_at->toIso8601String(),
            ])->values(),
            'inspections' => $this->history->bookings($user)->map(fn ($b) => [
                'property' => $b->inspection?->listing?->displayAddress(),
                'starts_at' => $b->inspection?->starts_at->toIso8601String(),
                'status' => $b->status,
            ])->values(),
            'enquiries' => $this->history->enquiries($user)->map(fn ($e) => [
                'property' => $e->listing?->displayAddress(),
                'message' => $e->message,
                'received_at' => $e->received_at->toIso8601String(),
            ])->values(),
            'documents_shared_with_you' => $this->history->disclosures($user)->map(fn ($d) => [
                'property' => $d->listing->displayAddress(),
                'sent_at' => $d->sent_at?->toIso8601String(),
            ])->values(),
            'signing_requests' => $this->history->signing($user)->map(fn ($s) => [
                'document' => $s->envelope->title,
                'signed_at' => $s->signed_at?->toIso8601String(),
                'declined_at' => $s->declined_at?->toIso8601String(),
            ])->values(),
        ];
    }

    /**
     * Deletes a buyer-only account. Searches and the profile go with it; offers and sale records stay
     * with the seller's records, as Sprint 7 and 8 set, but no longer point to this account.
     */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->delete();
        });
    }
}
