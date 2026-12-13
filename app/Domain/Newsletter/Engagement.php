<?php

namespace App\Domain\Newsletter;

use App\Domain\Contact\Models\Contact;
use App\Domain\Newsletter\Notifications\HotContactNotice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/**
 * The engagement score (Sprint 33.5): opens, clicks, homes viewed and visits to the agency's site
 * in the last 30 days. A hot contact rises in "who to call today" and the agent gets an alert.
 */
class Engagement
{
    public const POINTS = ['open' => 1, 'click' => 3, 'listing_view' => 2, 'site_visit' => 1];

    public const HOT = 12;

    public const WINDOW_DAYS = 30;

    public const COOKIE = 'soldly_known';

    public function record(Contact $contact, string $kind, ?int $listingId = null): void
    {
        $points = self::POINTS[$kind] ?? 0;
        if ($points === 0 || $contact->agency_id === null) {
            return;
        }
        DB::table('contact_engagements')->insert(['agency_id' => $contact->agency_id, 'contact_id' => $contact->id, 'kind' => $kind, 'points' => $points, 'listing_id' => $listingId, 'created_at' => now()]);
        $score = (int) DB::table('contact_engagements')->where('contact_id', $contact->id)->where('created_at', '>=', now()->subDays(self::WINDOW_DAYS))->sum('points');
        $contact->forceFill(['engagement_score' => min($score, 999), 'engaged_at' => now()])->save();
        if ($score >= self::HOT && ($contact->hot_alerted_at === null || $contact->hot_alerted_at->lt(now()->subDays(14))) && $contact->agent_id !== null) {
            $agent = User::query()->find($contact->agent_id);
            if ($agent !== null && $agent->roleIn((int) $contact->agency_id) !== null) {
                $contact->forceFill(['hot_alerted_at' => now()])->save();
                $agent->notify(new HotContactNotice($contact, $this->reasons($contact)));
            }
        }
    }

    /** @return list<string> what they did lately, newest first, in plain words */
    public function reasons(Contact $contact): array
    {
        $rows = DB::table('contact_engagements')->where('contact_id', $contact->id)->where('created_at', '>=', now()->subDays(self::WINDOW_DAYS))
            ->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind');
        $words = ['open' => ['opened an email', 'opened %d emails'], 'click' => ['clicked a link', 'clicked %d links'], 'listing_view' => ['viewed a home', 'viewed %d homes'], 'site_visit' => ['visited your site', 'visited your site on %d days']];
        $out = [];
        foreach ($words as $kind => [$one, $many]) {
            $n = (int) ($rows[$kind] ?? 0);
            if ($n > 0) {
                $out[] = $n === 1 ? $one : sprintf($many, $n);
            }
        }

        return $out;
    }

    /** Daily: scores fall as old activity leaves the 30-day window. */
    public function decay(): int
    {
        $stale = Contact::query()->where('engagement_score', '>', 0)->where('engaged_at', '<', now()->subDay())->get();
        foreach ($stale as $contact) {
            $score = (int) DB::table('contact_engagements')->where('contact_id', $contact->id)->where('created_at', '>=', now()->subDays(self::WINDOW_DAYS))->sum('points');
            $contact->forceFill(['engagement_score' => min($score, 999)])->save();
        }

        return $stale->count();
    }

    /**
     * The contact behind this visit to an agency's site: someone who came from one of the agency's
     * newsletters (the link carries their newsletter token), remembered with a cookie on that site.
     */
    public function visitor(Request $request, int $agencyId): ?Contact
    {
        $key = $request->query('k');
        if (is_string($key) && preg_match('/^[a-z0-9]{32,40}$/', $key) === 1) {
            $contactId = DB::table('newsletter_recipients')->join('newsletters', 'newsletters.id', '=', 'newsletter_recipients.newsletter_id')
                ->where('newsletter_recipients.token', $key)->where('newsletters.agency_id', $agencyId)->value('newsletter_recipients.contact_id');
            if ($contactId !== null) {
                Cookie::queue(self::COOKIE, $agencyId.'.'.$contactId, 60 * 24 * 90, null, null, null, true, false, 'lax');

                return Contact::query()->where('agency_id', $agencyId)->whereNull('opted_out_at')->find((int) $contactId);
            }
        }
        $cookie = $request->cookie(self::COOKIE);
        if (is_string($cookie) && preg_match('/^(\d+)\.(\d+)$/', $cookie, $m) === 1 && (int) $m[1] === $agencyId) {
            return Contact::query()->where('agency_id', $agencyId)->whereNull('opted_out_at')->find((int) $m[2]);
        }

        return null;
    }

    /** A known contact visited the agency's site: counted once a day. */
    public function visited(Request $request, int $agencyId): void
    {
        if (! $request->isMethodSafe() || ($contact = $this->visitor($request, $agencyId)) === null) {
            return;
        }
        if (! DB::table('contact_engagements')->where('contact_id', $contact->id)->where('kind', 'site_visit')->where('created_at', '>=', now()->startOfDay())->exists()) {
            $this->record($contact, 'site_visit');
        }
    }

    /** A known contact looked at a home: counted once a day for each home. */
    public function viewed(Request $request, int $agencyId, int $listingId): void
    {
        if (($contact = $this->visitor($request, $agencyId)) === null) {
            return;
        }
        if (! DB::table('contact_engagements')->where('contact_id', $contact->id)->where('kind', 'listing_view')->where('listing_id', $listingId)->where('created_at', '>=', now()->startOfDay())->exists()) {
            $this->record($contact, 'listing_view', $listingId);
        }
    }
}
