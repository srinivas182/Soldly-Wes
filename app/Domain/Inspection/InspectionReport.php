<?php

namespace App\Domain\Inspection;

use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\OfferRoom;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The vendor's weekly view of buyer interest: enquiries, inspections, attendance and feedback. */
class InspectionReport
{
    /**
     * @return array{address: string, weeks: list<array{week: string, enquiries: int, inspections: int, attendees: int, feedback: int, offers: int}>, totals: array{enquiries: int, inspections: int, attendees: int, repeat: int}, opinions: array<string, int>, prices: array<string, int>, comments: list<string>, offers: array{count: int, open: int, highest: string|null, status: string}}
     */
    public function for(Listing $listing): array
    {
        $zone = InspectionTimes::zone($listing);
        $start = ($listing->listed_at ?? $listing->created_at ?? now())->copy()->setTimezone($zone)->startOfWeek();
        $weeks = [];
        for ($week = $start->copy(); $week->lte(now()->setTimezone($zone)) && count($weeks) < 26; $week->addWeek()) {
            $from = $week->copy()->utc();
            $to = $week->copy()->addWeek()->utc();
            $weeks[] = [
                'week' => 'Week of '.$week->format('j M'),
                'enquiries' => DB::table('enquiries')->where('listing_id', $listing->id)->whereBetween('received_at', [$from, $to])->count(),
                'inspections' => Inspection::query()->where('listing_id', $listing->id)->whereNull('cancelled_at')->whereBetween('starts_at', [$from, $to])->count(),
                'attendees' => InspectionAttendance::query()->where('listing_id', $listing->id)->whereBetween('checked_in_at', [$from, $to])->count(),
                'feedback' => InspectionAttendance::query()->where('listing_id', $listing->id)->whereBetween('feedback_at', [$from, $to])->count(),
                'offers' => Offer::query()->visible()->where('listing_id', $listing->id)->whereBetween('created_at', [$from, $to])->count(),
            ];
        }
        $attendances = InspectionAttendance::query()->where('listing_id', $listing->id)->get();
        $opinions = array_fill_keys(array_keys(Feedback::OPINIONS), 0);
        $prices = array_fill_keys(array_keys(Feedback::PRICES), 0);
        $comments = [];
        foreach ($attendances as $a) {
            if (isset($a->feedback['opinion'], $opinions[$a->feedback['opinion']])) {
                $opinions[$a->feedback['opinion']]++;
            }
            if (isset($a->feedback['price'], $prices[$a->feedback['price']])) {
                $prices[$a->feedback['price']]++;
            }
            $comment = trim((string) ($a->feedback['comments'] ?? ''));
            if ($comment !== '') {
                $comments[] = $comment;
            }
        }

        return [
            'address' => $listing->displayAddress(),
            'weeks' => array_reverse($weeks),
            'totals' => [
                'enquiries' => DB::table('enquiries')->where('listing_id', $listing->id)->count(),
                'inspections' => Inspection::query()->where('listing_id', $listing->id)->whereNull('cancelled_at')->where('starts_at', '<=', now())->count(),
                'attendees' => $attendances->count(),
                'repeat' => $attendances->groupBy('contact_id')->filter(fn ($g) => $g->count() > 1)->count(),
            ],
            'opinions' => array_combine(array_values(Feedback::OPINIONS), array_values($opinions)),
            'prices' => array_combine(array_values(Feedback::PRICES), array_values($prices)),
            'comments' => array_slice($comments, 0, 20),
            'offers' => $this->offers($listing),
        ];
    }

    /**
     * Offers for the vendor: how many, the highest (unless offers are sealed) and where things stand.
     *
     * @return array{count: int, open: int, highest: string|null, status: string}
     */
    private function offers(Listing $listing): array
    {
        $offers = Offer::query()->visible()->with('current')->where('listing_id', $listing->id)->get();
        $sealed = OfferRoom::sealed($listing) !== null;
        $highest = $offers->filter(fn (Offer $o) => in_array($o->status, [...Offer::OPEN, 'accepted'], true))->sortByDesc(fn (Offer $o) => $o->current->price_cents ?? 0)->first();
        $accepted = $offers->firstWhere('status', 'accepted');

        return [
            'count' => $offers->count(),
            'open' => $offers->filter(fn (Offer $o) => $o->isOpen())->count(),
            'highest' => $sealed ? null : $highest?->current?->priceText(),
            'status' => match (true) {
                $accepted !== null => 'An offer has been accepted, subject to contract.',
                $sealed => 'Offers are sealed until the closing date.',
                $offers->isEmpty() => 'No offers yet.',
                default => 'Offers are being considered.',
            },
        ];
    }

    public static function generatedAt(): string
    {
        return Carbon::now('Australia/Sydney')->format('j M Y');
    }
}
