<?php

namespace App\Domain\Campaigns;

use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Brand\BrandKits;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\CampaignItem;
use App\Domain\Campaigns\Models\SocialAccount;
use App\Domain\Campaigns\Notifications\CampaignReady;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Just-listed and just-sold campaigns (Sprint 12.5): made from listing events with the agency's
 * settings for each moment, approved by the agent (or sent automatically), scheduled for the
 * send hour in the listing's state, then sent channel by channel.
 */
class Campaigns
{
    /** The note on a post the agent left out before sending (Sprint 46.3). */
    public const LEFT_OUT = 'Left out before sending.';

    public function __construct(
        private readonly MarketingData $data,
        private readonly PublicListings $public,
        private readonly BrandKits $brands,
        private readonly AuditLogger $audit,
        private readonly Outbox $outbox,
        private readonly Channels $channels,
    ) {}

    /**
     * The agency's settings for a moment, or the defaults.
     *
     * @return array{approval: string, channels: list<string>, audience: array{groups: list<string>, nearby: bool}, send_hour: int}
     */
    public function settings(Agency $agency, string $moment): array
    {
        $row = DB::table('campaign_settings')->where('agency_id', $agency->id)->where('moment', $moment)->first();
        $default = (array) config("campaigns.defaults.{$moment}", config('campaigns.defaults.just_listed'));
        if ($row === null) {
            return ['approval' => (string) $default['approval'], 'channels' => array_values((array) $default['channels']), 'audience' => ['groups' => array_values((array) $default['audience']['groups']), 'nearby' => (bool) $default['audience']['nearby']], 'send_hour' => 10];
        }
        $audience = (array) json_decode((string) $row->audience, true);

        return [
            'approval' => (string) $row->approval,
            'channels' => array_values(array_filter((array) json_decode((string) $row->channels, true), 'is_string')),
            'audience' => ['groups' => array_values(array_filter((array) ($audience['groups'] ?? []), 'is_string')), 'nearby' => (bool) ($audience['nearby'] ?? false)],
            'send_hour' => (int) $row->send_hour,
        ];
    }

    /**
     * @param  array{approval: string, channels: list<string>, groups: list<string>, nearby: bool, send_hour: int}  $data
     *
     * @throws ValidationException
     */
    public function saveSettings(Agency $agency, string $moment, array $data, User $by): void
    {
        if (! isset(Campaign::MOMENTS[$moment])) {
            throw ValidationException::withMessages(['moment' => 'Choose a moment.']);
        }
        $channels = array_values(array_intersect(array_keys((array) config('campaigns.channels')), $data['channels']));
        if (in_array('sms', $channels, true) && ! in_array($moment, (array) config('campaigns.sms_moments'), true)) {
            throw ValidationException::withMessages(['channels' => 'Text messages are only for just listed and open homes.']);
        }
        DB::table('campaign_settings')->updateOrInsert(['agency_id' => $agency->id, 'moment' => $moment], [
            'approval' => in_array($data['approval'], ['agent', 'automatic', 'off'], true) ? $data['approval'] : 'agent',
            'channels' => json_encode($channels),
            'audience' => json_encode(['groups' => array_values(array_intersect(array_keys((array) config('campaigns.groups')), $data['groups'])), 'nearby' => $data['nearby']]),
            'send_hour' => max(7, min(19, $data['send_hour'])),
            'updated_at' => now(), 'created_at' => now(),
        ]);
        $this->audit->log('campaigns.settings', $agency, [], ['moment' => $moment], $by);
    }

    /**
     * A listing moment happened: make the campaign (once per moment; new prices and open homes
     * at most once a day). Returns null when the agency has this moment off.
     */
    public function happened(Listing $listing, string $moment): ?Campaign
    {
        if ($listing->agency_id === null || ! isset(Campaign::MOMENTS[$moment]) || $listing->listing_type === ListingType::Rental) {
            return null;
        }
        $agency = Agency::query()->whereKey($listing->agency_id)->first();
        if ($agency === null) {
            return null;
        }
        $settings = $this->settings($agency, $moment);
        if ($settings['approval'] === 'off' || $settings['channels'] === []) {
            return null;
        }
        $recent = Campaign::query()->where('listing_id', $listing->id)->where('moment', $moment)
            ->when(in_array($moment, ['price_update', 'open_home'], true), fn ($q) => $q->where('created_at', '>=', now()->subDay()))->exists();
        if ($recent) {
            return null;
        }

        // Only when it has somewhere to go: social channels need a connected account (Sprint 24.2).
        $connected = SocialAccount::query()->where('agency_id', $agency->id)->where('enabled', true)->where('status', 'active')->pluck('provider')->all();
        $reachable = array_filter($settings['channels'], fn (string $c) => ! in_array($c, ['facebook', 'instagram', 'linkedin'], true) || in_array($c, $connected, true));
        if ($reachable === []) {
            return null;
        }

        $written = app(SocialCaptions::class)->write($listing, $moment); // one caption per platform (Sprint 46.1)
        $campaign = DB::transaction(function () use ($listing, $agency, $moment, $settings, $written): Campaign {
            $campaign = Campaign::query()->create([
                'agency_id' => $agency->id, 'listing_id' => $listing->id, 'moment' => $moment, 'token' => Str::lower(Str::random(24)),
                'caption' => $written['facebook'],
                'captions' => ['facebook' => $written['facebook'], 'instagram' => $written['instagram'], 'linkedin' => $written['linkedin']],
                'tone' => $written['tone'], 'alt_text' => $written['alt_text'],
                'email_subject' => $this->subject($listing, $moment),
                'email_intro' => null,
                'sms_text' => in_array('sms', $settings['channels'], true) ? $this->smsText($listing, $moment) : null,
            ]);
            foreach ($settings['channels'] as $channel) {
                if (in_array($channel, ['facebook', 'instagram', 'linkedin'], true)) {
                    foreach (SocialAccount::query()->where('agency_id', $agency->id)->where('provider', $channel)->where('enabled', true)->where('status', 'active')->get() as $account) {
                        CampaignItem::query()->create(['campaign_id' => $campaign->id, 'channel' => $channel, 'social_account_id' => $account->id]);
                    }
                } else {
                    CampaignItem::query()->create(['campaign_id' => $campaign->id, 'channel' => $channel]);
                }
            }

            return $campaign;
        });
        $this->audit->log('campaign.created', $campaign, [], ['moment' => $moment, 'approval' => $settings['approval']]);
        $this->outbox->record('campaign', $campaign->id, 'campaign.created', ['listing_id' => $listing->id, 'moment' => $moment], $agency->id);

        if ($settings['approval'] === 'automatic') {
            $this->schedule($campaign, $settings['send_hour']);
        } else {
            $agent = $listing->lead_agent_id !== null ? User::query()->find($listing->lead_agent_id) : null;
            $agent?->notify(new CampaignReady($campaign));
        }

        return $campaign;
    }

    /**
     * The agent checks the words and approves; or saves changes without sending yet.
     *
     * @param  array{caption?: string|null, captions?: array<string, string|null>, email_subject?: string|null, email_intro?: string|null, sms_text?: string|null, alt_text?: string|null, send_at?: string|null}  $edits
     *
     * @throws ValidationException
     */
    public function update(Campaign $campaign, array $edits, bool $approve, User $by): void
    {
        if (! in_array($campaign->status, ['waiting', 'scheduled'], true)) {
            throw ValidationException::withMessages(['campaign' => 'This campaign has already gone out.']);
        }
        $listing = Listing::acrossAgencies()->findOrFail($campaign->listing_id);
        if ($approve && ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer, ListingStatus::Sold], true)) {
            throw ValidationException::withMessages(['campaign' => 'A campaign goes out only once the listing is live.']);
        }
        $fill = [];
        if (isset($edits['captions'])) { // per platform (Sprint 46.1)
            $captions = $campaign->captions ?? [];
            foreach (array_keys(SocialCaptions::PLATFORMS) as $p) {
                if (array_key_exists($p, $edits['captions'])) {
                    $captions[$p] = trim((string) $edits['captions'][$p]);
                }
            }
            $fill['captions'] = array_filter($captions, fn ($c) => $c !== '');
            $fill['caption'] = $fill['captions']['facebook'] ?? $campaign->caption;
        }
        foreach (['caption', 'email_subject', 'email_intro', 'sms_text', 'alt_text'] as $field) {
            if (array_key_exists($field, $edits)) {
                $fill[$field] = $edits[$field] !== null && trim((string) $edits[$field]) !== '' ? trim((string) $edits[$field]) : null;
            }
        }
        if (isset($fill['sms_text']) && mb_strlen($fill['sms_text']) > 300) {
            throw ValidationException::withMessages(['sms_text' => 'Keep the text under 300 characters.']);
        }
        // A send time the agent chose (Sprint 46.3), in the listing's state, between now and 30 days.
        $at = null;
        if (isset($edits['send_at']) && $edits['send_at'] !== '') {
            $tz = (string) config('sale.timezones.'.strtoupper((string) $listing->state), 'Australia/Sydney');
            try {
                $at = Carbon::createFromFormat('Y-m-d\TH:i', (string) $edits['send_at'], $tz);
            } catch (Throwable) {
                $at = null;
            }
            if (! $at instanceof Carbon || $at->lte(now()) || $at->gt(now()->addDays(30))) {
                throw ValidationException::withMessages(['send_at' => 'Choose a time in the next 30 days.']);
            }
        }
        $campaign->forceFill($fill)->save();
        if ($approve) {
            $campaign->forceFill(['approved_by' => $by->id, 'approved_at' => now()])->save();
            $agency = Agency::query()->findOrFail($campaign->agency_id);
            $this->schedule($campaign, $this->settings($agency, $campaign->moment)['send_hour']);
        }
        if ($at !== null && ($approve || $campaign->status === 'scheduled')) {
            $campaign->forceFill(['status' => 'scheduled', 'scheduled_at' => $at->utc()])->save();
            $fill['send_at'] = $at->toIso8601String();
        }
        $this->audit->log($approve ? 'campaign.approved' : 'campaign.edited', $campaign, [], ['fields' => array_keys($fill)], $by);
    }

    /** Write the social captions again in another tone (Sprint 46.1). */
    public function rewrite(Campaign $campaign, string $tone, User $by): void
    {
        if (! in_array($campaign->status, ['waiting', 'scheduled'], true)) {
            throw ValidationException::withMessages(['campaign' => 'This campaign has already gone out.']);
        }
        $listing = Listing::acrossAgencies()->findOrFail($campaign->listing_id);
        $w = app(SocialCaptions::class)->write($listing, $campaign->moment, $tone);
        $campaign->forceFill([
            'caption' => $w['facebook'], 'captions' => ['facebook' => $w['facebook'], 'instagram' => $w['instagram'], 'linkedin' => $w['linkedin']],
            'tone' => $w['tone'], 'alt_text' => $w['alt_text'],
        ])->save();
        $this->audit->log('campaign.rewritten', $campaign, [], ['tone' => $w['tone']], $by);
    }

    /**
     * Leave one post out before sending, or put it back (Sprint 46.3). The rest of the campaign still
     * goes; email and SMS are left out the same way.
     *
     * @throws ValidationException
     */
    public function include(Campaign $campaign, CampaignItem $item, bool $include, User $by): void
    {
        if (! in_array($campaign->status, ['waiting', 'scheduled'], true) || $item->campaign_id !== $campaign->id) {
            throw ValidationException::withMessages(['campaign' => 'This campaign has already gone out.']);
        }
        if ($include && $item->status === 'skipped' && $item->error === self::LEFT_OUT) {
            $item->forceFill(['status' => 'pending', 'error' => null])->save();
        } elseif (! $include && $item->status === 'pending') {
            $item->forceFill(['status' => 'skipped', 'error' => self::LEFT_OUT])->save();
        } else {
            return;
        }
        $this->audit->log($include ? 'campaign.item_included' : 'campaign.item_left_out', $campaign, [], ['channel' => $item->channel], $by);
    }

    public function cancel(Campaign $campaign, User $by): void
    {
        if (! in_array($campaign->status, ['waiting', 'scheduled'], true)) {
            throw ValidationException::withMessages(['campaign' => 'This campaign has already gone out.']);
        }
        $campaign->forceFill(['status' => 'cancelled'])->save();
        $this->audit->log('campaign.cancelled', $campaign, [], [], $by);
    }

    /** The next send hour in the listing's state: today if it's still ahead, else tomorrow. */
    public function schedule(Campaign $campaign, int $hour): void
    {
        $listing = Listing::acrossAgencies()->findOrFail($campaign->listing_id);
        $tz = (string) config('sale.timezones.'.strtoupper((string) $listing->state), 'Australia/Sydney');
        $local = now($tz);
        $at = $local->copy()->setTime($hour, 0);
        if ($at->lte($local)) {
            // Already past the hour today: send now if it's still daytime, else at the hour tomorrow.
            $at = $local->hour < 19 && $local->hour >= 8 ? $local->copy()->addMinute() : $at->addDay();
        }
        $campaign->forceFill(['status' => 'scheduled', 'scheduled_at' => $at->utc()])->save();
    }

    /** Send campaigns that are due, and retry items left pending (SMS in quiet hours). */
    public function tick(): int
    {
        $sent = 0;
        $due = Campaign::query()->whereIn('status', ['scheduled', 'sending'])->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->limit(50)->get();
        foreach ($due as $campaign) {
            $listing = Listing::acrossAgencies()->find($campaign->listing_id);
            if ($listing === null || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer, ListingStatus::Sold], true)) {
                $campaign->forceFill(['status' => 'cancelled'])->save();

                continue;
            }
            $campaign->forceFill(['status' => 'sending'])->save();
            foreach ($campaign->items()->where('status', 'pending')->get() as $item) {
                try {
                    $this->channels->send($campaign, $item, $listing);
                } catch (Throwable $e) {
                    report($e);
                    $item->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)])->save();
                }
            }
            if (! $campaign->items()->where('status', 'pending')->exists()) {
                $campaign->forceFill(['status' => 'sent', 'sent_at' => now()])->save();
                $this->outbox->record('campaign', $campaign->id, 'campaign.sent', ['listing_id' => $listing->id, 'moment' => $campaign->moment], $campaign->agency_id);
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Results in one place.
     *
     * @return array{reach: int, clicks: int, emails: int, opened: int, email_clicks: int, unsubscribed: int, texts: int, letterboxes: int, visits: int, leads: int}
     */
    public function results(Campaign $campaign): array
    {
        $items = $campaign->items()->get();
        $email = $items->firstWhere('channel', 'email');
        $recipients = $email !== null ? DB::table('campaign_recipients')->where('campaign_item_id', $email->id) : null;

        return [
            'reach' => (int) $items->whereIn('channel', ['facebook', 'instagram', 'linkedin'])->sum(fn (CampaignItem $i) => (int) ($i->metrics['reach'] ?? 0)),
            'clicks' => (int) $items->whereIn('channel', ['facebook', 'instagram', 'linkedin'])->sum(fn (CampaignItem $i) => (int) ($i->metrics['clicks'] ?? 0)),
            'emails' => $recipients !== null ? (clone $recipients)->whereNotNull('sent_at')->count() : 0,
            'opened' => $recipients !== null ? (clone $recipients)->whereNotNull('opened_at')->count() : 0,
            'email_clicks' => $recipients !== null ? (clone $recipients)->whereNotNull('clicked_at')->count() : 0,
            'unsubscribed' => $recipients !== null ? (clone $recipients)->whereNotNull('unsubscribed_at')->count() : 0,
            'texts' => (int) ($items->firstWhere('channel', 'sms')->metrics['sent'] ?? 0),
            'letterboxes' => (int) DB::table('letterbox_orders')->where('campaign_id', $campaign->id)->where('status', 'delivered')->sum('quantity'),
            'visits' => $campaign->visits,
            'leads' => DB::table('pipeline_deals')->where('campaign_id', $campaign->id)->count(),
        ];
    }

    /** Words for the post, drafted by AI in the agency's voice when available, else from a plain pattern. */
    public function caption(Listing $listing, string $moment): string
    {
        $d = $this->data->for($listing);
        $l = $d['listing'];
        $url = $l['url'];
        $plain = match ($moment) {
            'sold' => "Just sold in {$l['suburb']}.".($l['price'] !== 'Sold' ? " {$l['price']}." : '')." Thinking of selling? See what your home is worth: {$l['estimate_url']}",
            'under_offer' => "Under offer in {$l['suburb']}: {$l['headline']}. {$url}",
            'price_update' => "New price in {$l['suburb']}: {$l['headline']}. {$l['price']}. {$url}",
            'open_home' => "Open home in {$l['suburb']}: {$l['headline']}. See the times and every photo: {$url}",
            default => "Just listed in {$l['suburb']}: {$l['headline']}. ".implode(' · ', $l['facts']).". {$l['price']}. See every photo: {$url}",
        };
        $ai = app(AiClient::class);
        if (! $ai->available()) {
            return $plain;
        }
        try {
            $facts = 'Moment: '.Campaign::MOMENTS[$moment].". Suburb: {$l['suburb']}. Headline: {$l['headline']}. Facts: ".implode(', ', $l['facts']).". Price shown: {$l['price']}. Link: ".($moment === 'sold' ? $l['estimate_url'] : $url).'.';
            $text = trim($ai->complete((string) config('ai.models.writer'), trim('You write one social media post for an Australian real estate agency about a property. 2 to 4 short sentences, plain Australian English, at most 2 emojis, then the link on its own line. Use only the facts given; never invent features, prices or claims; never state a price other than the one given. '.$this->brands->forListing($listing)->voice()),
                [['type' => 'text', 'text' => $facts]], 300)->text);

            return $text !== '' && mb_strlen($text) <= 1500 ? $text : $plain;
        } catch (Throwable) {
            return $plain;
        }
    }

    private function subject(Listing $listing, string $moment): string
    {
        $suburb = (string) $listing->suburb_name;

        return match ($moment) {
            'sold' => "Just sold in {$suburb}",
            'under_offer' => "Under offer in {$suburb}",
            'price_update' => "New price: {$this->public->typeLabel($listing)} in {$suburb}",
            'open_home' => "Open home this week in {$suburb}",
            default => "Just listed: {$this->public->typeLabel($listing)} in {$suburb}",
        };
    }

    private function smsText(Listing $listing, string $moment): string
    {
        $d = $this->data->for($listing)['listing'];

        return ($moment === 'open_home' ? 'Open home' : 'Just listed').' in '.$d['suburb'].': '.implode(', ', $d['facts']).'. '.$d['url'];
    }

    /** The campaign for an estimate page visit: a ?c= token, or a just-sold card's listing. */
    public static function fromReference(?string $token, ?string $listingPublicId): ?Campaign
    {
        if ($token !== null && $token !== '') {
            return Campaign::query()->where('token', $token)->first();
        }
        if ($listingPublicId !== null && $listingPublicId !== '') {
            $listingId = Listing::acrossAgencies()->where('public_id', $listingPublicId)->value('id');

            return $listingId !== null ? Campaign::query()->where('listing_id', $listingId)->where('moment', 'sold')->where('status', '!=', 'cancelled')->latest('id')->first() : null;
        }

        return null;
    }

    public static function localTime(Carbon $utc, string $state): string
    {
        return $utc->copy()->setTimezone((string) config('sale.timezones.'.strtoupper($state), 'Australia/Sydney'))->format('D j M, g:ia');
    }
}
