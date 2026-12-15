<?php

namespace App\Domain\Leads;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Offer\Models\Offer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How likely a buyer is to buy a listing (Sprint 47.3): 0 to 100, banded hot (70+), warm (40–69) or
 * cold, always with the reasons. Plain points from what we already hold; the agency can see them.
 * AI never sets the score. Buyers never see it; the seller never sees it next to a name.
 */
class BuyerScores
{
    public const HOT = 70;

    public const WARM = 40;

    /** Points for each signal, shown to agencies as they are. */
    public const POINTS = [
        'enquired' => 10, 'requested' => 5, 'booked' => 10, 'attended' => 15, 'came_back' => 20, 'private' => 15, 'second_look' => 10,
        'love' => 15, 'like' => 8, 'not_for_me' => -15, 'price_ok' => 10, 'too_high' => -5, 'wants_contract' => 15,
        'hot' => 15, 'warm' => 5, 'cold' => -10,
        'pre_approved' => 15, 'cash_buyer' => 10, 'needs_to_sell' => -10, 'just_looking' => -15,
    ];

    public const LABELS = [
        'enquired' => 'Enquired about the home', 'requested' => 'Asked for a private inspection', 'booked' => 'Booked to inspect',
        'attended' => 'Came to an inspection', 'came_back' => 'Came back again', 'private' => 'Had a private inspection',
        'second_look' => 'Wants a second look', 'love' => 'Said they loved it', 'like' => 'Said they liked it', 'not_for_me' => 'Said it’s not for them',
        'price_ok' => 'Thinks the price is about right or good value', 'too_high' => 'Thinks the price is too high', 'wants_contract' => 'Asked for the contract',
        'hot' => 'Agent marked them hot', 'warm' => 'Agent marked them warm', 'cold' => 'Agent marked them cold',
        'pre_approved' => 'Pre-approved finance', 'cash_buyer' => 'Cash buyer', 'needs_to_sell' => 'Needs to sell first', 'just_looking' => 'Just looking',
        'offer' => 'Made an offer', 'quiet' => 'Nothing from them for a while',
    ];

    /** Days without activity before the score starts to drop, and the most it drops. */
    public const QUIET_AFTER = 21;

    public const QUIET_MAX = 20;

    /**
     * @return array{score: int, band: string, reasons: list<array{key: string, label: string, points: int}>}
     */
    public function score(Enquiry $enquiry): array
    {
        $contacts = $this->contactIds($enquiry);
        $listing = (int) $enquiry->listing_id;
        $attendances = InspectionAttendance::query()->with('inspection')->where('listing_id', $listing)->whereIn('contact_id', $contacts)->orderBy('checked_in_at')->get();
        $bookings = InspectionBooking::query()->with('inspection')->whereIn('contact_id', $contacts)->whereHas('inspection', fn ($q) => $q->where('listing_id', $listing))
            ->whereIn('status', ['booked', 'attended'])->get();
        $offer = $contacts === [] ? null : Offer::query()->where('listing_id', $listing)->whereIn('contact_id', $contacts)->whereNotIn('status', ['withdrawn'])->latest('id')->first();

        $hits = [];
        $stage = (string) ($enquiry->meta['stage'] ?? '');
        if ($attendances->isEmpty() && $bookings->isEmpty() && $stage === 'requested') {
            $hits[] = 'requested';
        } elseif ($attendances->isEmpty() && $bookings->isNotEmpty()) {
            $hits[] = 'booked';
        } elseif ($attendances->isEmpty()) {
            $hits[] = 'enquired';
        }
        if ($attendances->isNotEmpty()) {
            $hits[] = 'attended';
        }
        if ($attendances->count() > 1) {
            $hits[] = 'came_back';
        }
        if ($attendances->contains(fn (InspectionAttendance $a) => $a->inspection?->type === InspectionType::Private)
            || $bookings->contains(fn (InspectionBooking $b) => $b->inspection?->type === InspectionType::Private)) {
            $hits[] = 'private';
        }
        $tags = $attendances->flatMap(fn (InspectionAttendance $a) => $a->tags ?? [])->unique()->values()->all();
        foreach (['second_look', 'pre_approved', 'cash_buyer', 'needs_to_sell', 'just_looking'] as $tag) {
            if (in_array($tag, $tags, true)) {
                $hits[] = $tag;
            }
        }
        $withFeedback = $attendances->filter(fn (InspectionAttendance $a) => $a->feedback !== null)->sortBy('feedback_at')->last();
        $feedback = $withFeedback?->feedback ?? [];
        if (isset($feedback['opinion']) && in_array($feedback['opinion'], ['love', 'like', 'not_for_me'], true)) {
            $hits[] = $feedback['opinion'];
        }
        if (in_array($feedback['price'] ?? null, ['about_right', 'good_value'], true)) {
            $hits[] = 'price_ok';
        } elseif (($feedback['price'] ?? null) === 'too_high') {
            $hits[] = 'too_high';
        }
        if (($feedback['wants_contract'] ?? false) === true) {
            $hits[] = 'wants_contract';
        }
        // The agent's own mark, unless it is only the one their feedback set (counted once, as feedback).
        $marked = $attendances->filter(fn (InspectionAttendance $a) => $a->interest !== null)->last();
        if ($marked !== null) {
            $implied = match ($marked->feedback['opinion'] ?? null) {
                'love' => 'hot', 'like' => 'warm', 'not_for_me' => 'cold', default => null,
            };
            if ($marked->interest !== $implied) {
                $hits[] = (string) $marked->interest;
            }
        }

        $reasons = array_map(fn (string $k) => ['key' => $k, 'label' => self::LABELS[$k], 'points' => self::POINTS[$k]], array_values(array_unique($hits)));
        $total = array_sum(array_column($reasons, 'points'));
        $last = collect([$enquiry->received_at, ...$attendances->pluck('checked_in_at'), ...$attendances->pluck('feedback_at'), ...$bookings->pluck('created_at')])
            ->filter()->max();
        $quiet = $last instanceof Carbon ? (int) floor($last->diffInDays(now())) - self::QUIET_AFTER : 0;
        if ($quiet > 0) {
            $drop = -min(self::QUIET_MAX, $quiet);
            $reasons[] = ['key' => 'quiet', 'label' => self::LABELS['quiet'], 'points' => $drop];
            $total += $drop;
        }
        if ($offer !== null) {
            // An offer says it all.
            $reasons = [['key' => 'offer', 'label' => self::LABELS['offer'], 'points' => 100], ...$reasons];
            $total = 100;
        }
        $score = max(0, min(100, $total));

        return ['score' => $score, 'band' => $score >= self::HOT ? 'hot' : ($score >= self::WARM ? 'warm' : 'cold'), 'reasons' => $reasons];
    }

    public function rescore(Enquiry $enquiry): Enquiry
    {
        if ($enquiry->listing_id === null) {
            return $enquiry;
        }
        $s = $this->score($enquiry);
        $enquiry->forceFill(['score' => $s['score'], 'score_band' => $s['band'], 'score_reasons' => $s['reasons'], 'scored_at' => now()])->saveQuietly();

        return $enquiry;
    }

    /** Rescore every enquiry from this person on this listing. */
    public function rescoreContact(int $listingId, int $contactId): void
    {
        $contact = DB::table('contacts')->where('id', $contactId)->first(['email', 'mobile']);
        Enquiry::acrossAgencies()->where('listing_id', $listingId)->where(function ($q) use ($contactId, $contact) {
            $q->whereJsonContains('meta->contact_id', $contactId);
            if ($contact !== null && is_string($contact->email) && $contact->email !== '') {
                $q->orWhereRaw('lower(email) = ?', [mb_strtolower($contact->email)]);
            }
            if ($contact !== null && is_string($contact->mobile) && $contact->mobile !== '') {
                $q->orWhere('phone', $contact->mobile);
            }
        })->get()->each(fn (Enquiry $e) => $this->rescore($e));
    }

    /**
     * The contacts behind an enquiry, among those who booked, came to or made an offer on this listing.
     *
     * @return list<int>
     */
    private function contactIds(Enquiry $enquiry): array
    {
        $ids = [];
        if (isset($enquiry->meta['contact_id'])) {
            $ids[] = (int) $enquiry->meta['contact_id'];
        }
        $email = is_string($enquiry->email) && $enquiry->email !== '' ? mb_strtolower($enquiry->email) : null;
        $phone = is_string($enquiry->phone) && $enquiry->phone !== '' ? $enquiry->phone : null;
        if ($email !== null || $phone !== null) {
            /** @var Collection<int, int> $related */
            $related = InspectionAttendance::query()->where('listing_id', $enquiry->listing_id)->pluck('contact_id')
                ->concat(InspectionBooking::query()->whereHas('inspection', fn ($q) => $q->where('listing_id', $enquiry->listing_id))->pluck('contact_id'))
                ->concat(Offer::query()->where('listing_id', $enquiry->listing_id)->pluck('contact_id'))->unique();
            $ids = [...$ids, ...DB::table('contacts')->whereIn('id', $related->all())
                ->where(fn ($q) => $q->when($email !== null, fn ($w) => $w->orWhereRaw('lower(email) = ?', [$email]))->when($phone !== null, fn ($w) => $w->orWhere('mobile', $phone)))
                ->pluck('id')->map(fn ($id) => (int) $id)->all()];
        }

        return array_values(array_unique($ids));
    }
}
