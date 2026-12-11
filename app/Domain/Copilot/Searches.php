<?php

namespace App\Domain\Copilot;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Contact\Models\Contact;
use App\Domain\Dashboard\ActionDashboard;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Shared\Search\GlobalSearch;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Plain-language questions about the agent's own database (Sprint 14.5). The model only chooses one
 * of these searches and its settings; SoldSolo runs the search itself, within what the agent may
 * see, so it can't read anything it shouldn't. Searches don't count towards the allowance.
 */
class Searches
{
    public const TYPES = [
        'inspected_no_offer' => 'Buyers who inspected but haven’t made an offer',
        'enquired' => 'Buyers who enquired',
        'hot_buyers' => 'Buyers marked hot at an inspection',
        'listings_no_enquiry' => 'Your listings with no enquiry lately',
        'buyers_waiting' => 'Buyers waiting for a reply',
        'open_offers' => 'Offers waiting for an answer',
    ];

    public function __construct(private readonly AiClient $ai, private readonly ActionDashboard $dashboard) {}

    /**
     * Works out which search a question is, or null when it isn't one.
     *
     * @return array{type: string, listing_id: int|null, listing: string|null, days: int|null}|null
     */
    public function understand(string $question, User $user, string $area): ?array
    {
        $q = Str::lower($question);
        $guess = match (true) {
            str_contains($q, 'inspect') && preg_match("/(no|n't|n’t|not|without)\\b[^.?]*\\boffers?\\b/u", $q) === 1 => 'inspected_no_offer',
            str_contains($q, 'no enquir') || str_contains($q, 'no enquiries') => 'listings_no_enquiry',
            str_contains($q, 'waiting') && str_contains($q, 'repl') => 'buyers_waiting',
            str_contains($q, 'hot') && str_contains($q, 'buyer') => 'hot_buyers',
            str_contains($q, 'offer') && (str_contains($q, 'open') || str_contains($q, 'waiting') || str_contains($q, 'current')) => 'open_offers',
            str_contains($q, 'enquired') || str_contains($q, 'who asked about') => 'enquired',
            default => null,
        };
        $type = $guess;
        $listingWords = null;
        $days = preg_match('/(\d+)\s*days?/', $q, $m) === 1 ? (int) $m[1] : (str_contains($q, 'this week') ? 7 : (str_contains($q, 'this month') ? 30 : null));
        if ($type === null && $this->ai->available() && preg_match('/\b(who|which|list|show|find|buyers?|listings?|contacts?)\b/', $q) === 1) {
            try {
                $json = $this->ai->complete((string) config('copilot.fast_model'), 'Classify a real estate agent’s question about their own database. Reply with JSON only.',
                    [['type' => 'text', 'text' => 'Search types: '.json_encode(array_keys(self::TYPES)).'. Reply {"type": one of them or null if the question isn’t a search, "listing": the address words mentioned or null, "days": a number of days or null}. Question: '.Str::limit($question, 400)]], 200)->json();
                $type = is_string($json['type'] ?? null) && isset(self::TYPES[$json['type']]) ? $json['type'] : null;
                $listingWords = is_string($json['listing'] ?? null) ? $json['listing'] : null;
                $days = isset($json['days']) && is_numeric($json['days']) ? (int) $json['days'] : $days;
            } catch (AiException) {
                return null;
            }
        }
        if ($type === null) {
            return null;
        }
        $listingWords ??= preg_match('/\b(\d+[a-z]?\s+[a-z]+(?:\s+(?:st|street|rd|road|ave|avenue|pde|parade|cres|crescent|dr|drive|ct|court|pl|place|ln|lane|tce|terrace))?)\b/i', $question, $m) === 1 ? $m[1] : null;

        return ['type' => $type, 'listing_id' => $listingWords !== null ? $this->findListing($user, $area, $listingWords) : null, 'listing' => $listingWords, 'days' => $days];
    }

    /**
     * @param  array{type: string, listing_id?: int|null, days?: int|null}  $query
     * @return list<array{label: string, detail: string|null, href: string|null}>
     */
    public function run(User $user, int $agencyId, string $area, array $query): array
    {
        $mine = $this->dashboard->listingIds($user, $area);
        $listings = isset($query['listing_id']) ? $mine->intersect([(int) $query['listing_id']])->values() : $mine;
        $days = max(1, min(365, (int) ($query['days'] ?? 14)));
        $contact = fn (?Contact $c, ?string $detail) => ['label' => $c?->displayName() ?? 'Buyer', 'detail' => $detail, 'href' => $c !== null && $area === 'agency' ? "/agency/contacts/{$c->id}" : null]; // agents open people from the inbox

        $rows = match ($query['type']) {
            'inspected_no_offer' => InspectionAttendance::query()->with(['contact', 'listing'])->whereIn('listing_id', $listings)->get()
                ->filter(fn (InspectionAttendance $a) => $a->contact !== null && ! Offer::query()->withoutGlobalScopes()->where('listing_id', $a->listing_id)->where('contact_id', $a->contact_id)->exists())
                ->unique(fn (InspectionAttendance $a) => $a->contact_id.':'.$a->listing_id)
                ->map(fn (InspectionAttendance $a) => $contact($a->contact, 'Inspected '.$a->listing?->displayAddress().($a->interest !== null ? ' · '.strtolower(InspectionAttendance::INTEREST[$a->interest] ?? $a->interest) : ''))),
            'hot_buyers' => InspectionAttendance::query()->with(['contact', 'listing'])->whereIn('listing_id', $listings)->where('interest', 'hot')->get()
                ->filter(fn (InspectionAttendance $a) => $a->contact !== null)->unique('contact_id')
                ->map(fn (InspectionAttendance $a) => $contact($a->contact, 'Hot at '.$a->listing?->displayAddress())),
            'enquired' => Enquiry::query()->withoutGlobalScopes()->whereIn('listing_id', $listings)->where('received_at', '>=', now()->subDays($days))->latest('received_at')->get()
                ->unique(fn (Enquiry $e) => strtolower((string) $e->email).$e->phone)
                ->map(fn (Enquiry $e) => ['label' => (string) $e->name, 'detail' => $e->source->label().' · '.$e->received_at->timezone('Australia/Sydney')->format('j M'), 'href' => "/{$area}/inbox"]),
            'listings_no_enquiry' => Listing::acrossAgencies()->whereIn('id', $mine)->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])->get()
                ->filter(fn (Listing $l) => ! Enquiry::query()->withoutGlobalScopes()->where('listing_id', $l->id)->where('received_at', '>=', now()->subDays($days))->exists())
                ->map(fn (Listing $l) => ['label' => $l->displayAddress(), 'detail' => "No enquiry in {$days} days", 'href' => GlobalSearch::listingUrl($area, $l)]),
            'buyers_waiting' => Conversation::query()->with('contact')->where('agency_id', $agencyId)->whereNotNull('waiting_since')->where('status', 'open')
                ->where(fn ($q) => $q->whereIn('listing_id', $mine)->orWhere('assigned_to', $user->id))->orderBy('waiting_since')->get()
                ->map(fn (Conversation $c) => ['label' => $c->contact?->displayName() ?? 'Buyer', 'detail' => 'Waiting since '.$c->waiting_since?->timezone('Australia/Sydney')->format('j M g:ia'), 'href' => "/{$area}/inbox/{$c->id}"]),
            'open_offers' => Offer::query()->withoutGlobalScopes()->with(['current'])->whereIn('listing_id', $listings)->whereIn('status', ['submitted', 'countered'])->get()
                ->map(fn (Offer $o) => ['label' => (Listing::acrossAgencies()->whereKey($o->listing_id)->first()?->displayAddress() ?? 'Listing').': offer '.$o->id, 'detail' => $o->statusLabel(), 'href' => '/'.$area.'/offers']),
            default => collect(),
        };

        return array_values($rows->take(100)->values()->all());
    }

    /** @param  array{type: string, listing?: string|null, days?: int|null}  $query */
    public static function describe(array $query): string
    {
        return (self::TYPES[$query['type']] ?? 'Search').(($query['listing'] ?? null) !== null ? ' at '.$query['listing'] : '').(($query['days'] ?? null) !== null ? " (last {$query['days']} days)" : '');
    }

    private function findListing(User $user, string $area, string $words): ?int
    {
        $needle = Str::lower(preg_replace('/\b(st|street|rd|road)\b/i', '', $words) ?? $words);
        foreach (Listing::acrossAgencies()->whereIn('id', $this->dashboard->listingIds($user, $area))->get() as $l) {
            if (str_contains(Str::lower($l->displayAddress()), trim($needle))) {
                return $l->id;
            }
        }

        return null;
    }
}
