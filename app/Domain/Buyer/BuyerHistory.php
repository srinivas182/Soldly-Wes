<?php

namespace App\Domain\Buyer;

use App\Domain\Buyer\Models\BuyerLink;
use App\Domain\Buyer\Models\BuyerProfile;
use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Offer\Models\Offer;
use App\Domain\Vault\Models\DisclosureLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything a buyer did on SoldSolo before (or without) signing in, attached to their account.
 *
 * Offers, inspection bookings, enquiries, disclosure links and signing requests were all made with
 * an email and a mobile, and reached by private links. Once the account's email is verified (and,
 * where used, its mobile), the matching records are claimed: recorded in buyer_links so they stay
 * with the account. Private links keep working for anyone who never signs in.
 */
class BuyerHistory
{
    public const TYPES = ['contact', 'enquiry', 'disclosure_link', 'envelope_signer'];

    /**
     * Claims anything new that matches the account's verified email or mobile. Safe to call often.
     *
     * @return int how many records were newly claimed
     */
    public function claim(User $user): int
    {
        $email = $user->hasVerifiedEmail() ? mb_strtolower(trim($user->email)) : null;
        $mobile = BuyerProfile::query()->where('user_id', $user->id)->first()?->verifiedMobile();
        if ($email === null && $mobile === null) {
            return 0;
        }

        $rows = [];
        $add = function (string $type, iterable $ids, string $by) use (&$rows, $user): void {
            foreach ($ids as $id) {
                $rows[$type.':'.$id] ??= ['user_id' => $user->id, 'linkable_type' => $type, 'linkable_id' => (int) $id, 'matched_by' => $by, 'created_at' => now()];
            }
        };

        foreach (['email' => $email, 'mobile' => $mobile] as $by => $value) {
            if ($value === null) {
                continue;
            }
            $match = fn (Builder $q, string $column) => $by === 'email' ? $q->whereRaw("lower({$column}) = ?", [$value]) : $q->where($column, $value);

            $add('contact', $match(Contact::query()->whereNull('merged_into_id'), $by === 'email' ? 'email' : 'mobile')->pluck('id'), $by);
            $add('disclosure_link', $match(DisclosureLink::query(), $by === 'email' ? 'email' : 'mobile')->pluck('id'), $by);
            $add('envelope_signer', $match(EnvelopeSigner::query()->where('role', 'buyer'), $by === 'email' ? 'email' : 'mobile')->pluck('id'), $by);
            if ($by === 'email') {
                $add('enquiry', $match(Enquiry::query()->withoutGlobalScopes(), 'email')->pluck('id'), $by);
            }
        }

        if ($rows === []) {
            return 0;
        }

        return DB::table('buyer_links')->insertOrIgnore(array_values($rows));
    }

    /**
     * @return list<int>
     */
    public function ids(User $user, string $type): array
    {
        return array_values(BuyerLink::query()->where('user_id', $user->id)->where('linkable_type', $type)->pluck('linkable_id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * @return Collection<int, Offer>
     */
    public function offers(User $user): Collection
    {
        return Offer::query()
            ->whereIn('contact_id', $this->ids($user, 'contact'))
            ->with(['listing', 'current'])
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, InspectionBooking>
     */
    public function bookings(User $user): Collection
    {
        return InspectionBooking::query()
            ->whereIn('contact_id', $this->ids($user, 'contact'))
            ->with(['inspection.listing' => fn ($q) => $q->withoutGlobalScopes()])
            ->latest('id')
            ->get();
    }

    /**
     * Enquiries the buyer sent: claimed ones, plus any made while signed in.
     *
     * @return Collection<int, Enquiry>
     */
    public function enquiries(User $user): Collection
    {
        $ids = $this->ids($user, 'enquiry');

        return Enquiry::query()->withoutGlobalScopes()
            ->where(fn ($q) => $q->whereIn('id', $ids)->orWhere('buyer_id', $user->id))
            ->with(['listing' => fn ($q) => $q->withoutGlobalScopes()])
            ->latest('received_at')
            ->limit(100)
            ->get();
    }

    /**
     * @return Collection<int, DisclosureLink>
     */
    public function disclosures(User $user): Collection
    {
        return DisclosureLink::query()
            ->whereIn('id', $this->ids($user, 'disclosure_link'))
            ->whereNull('revoked_at')
            ->with('listing')
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, EnvelopeSigner>
     */
    public function signing(User $user): Collection
    {
        return EnvelopeSigner::query()
            ->whereIn('id', $this->ids($user, 'envelope_signer'))
            ->with(['envelope.listing'])
            ->latest('id')
            ->get();
    }
}
