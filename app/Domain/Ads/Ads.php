<?php

namespace App\Domain\Ads;

use App\Domain\Ads\Jobs\LaunchAd;
use App\Domain\Ads\Platforms\AdPlatform;
use App\Domain\Ads\Platforms\AdsFailed;
use App\Domain\Ads\Platforms\GoogleAds;
use App\Domain\Ads\Platforms\MetaAds;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Ai\AiClient;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Brand\BrandKits;
use App\Domain\Contact\Models\Contact;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Marketing\Templates\SocialImageRenderer;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Paid ads (Sprint 33.8). "Promote" makes a draft with AI-written words and brand images in every
 * size; a principal approves it before anything is spent. It runs through Soldly's Meta and Google
 * accounts (or the agency's own), the spend plus Soldly's margin goes on the agency's invoice, and
 * the results come back to the listing, the agent and the vendor report.
 */
class Ads
{
    public const SIZES = ['square', 'portrait', 'story', 'link'];

    public function __construct(
        private readonly MarketingData $data,
        private readonly SocialImageRenderer $images,
        private readonly MediaStore $store,
        private readonly BrandKits $brands,
        private readonly Settings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function canApprove(User $user, int $agencyId): bool
    {
        return in_array($user->roleIn($agencyId), [AgencyRole::Principal, AgencyRole::Admin], true);
    }

    public function platform(string $key): AdPlatform
    {
        return $key === 'google' ? app(GoogleAds::class) : app(MetaAds::class);
    }

    /**
     * The account an ad runs on: the agency's own when connected, else Soldly's.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    public function account(int $agencyId, string $platform): array
    {
        $own = DB::table('ad_accounts')->where('agency_id', $agencyId)->where('platform', $platform)->where('status', 'active')->first(['account_id', 'credentials']);
        if ($own !== null) {
            /** @var array<string, string> $creds */
            $creds = (array) json_decode(decrypt((string) $own->credentials), true);

            return ['own', ['account_id' => (string) $own->account_id, 'customer_id' => (string) $own->account_id, ...$creds]];
        }

        return ['soldly', array_map('strval', (array) config("ads.{$platform}"))];
    }

    /** "Promote": a draft for a listing (more buyers) or for the agent (more appraisal requests). */
    public function start(Agency $agency, User $agent, ?Listing $listing): AdCampaign
    {
        app(AgentTools::class)->ensure($agency->id, $listing !== null && $listing->lead_agent_id !== null ? $listing->lead_agent_id : $agent->id, 'ads');
        if ($listing !== null) {
            abort_unless($listing->agency_id === $agency->id, 404);
            if (! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)) {
                throw ValidationException::withMessages(['listing' => 'Only live listings can be promoted.']);
            }
        }
        $suburb = $listing?->suburb_id !== null ? Suburb::query()->find($listing->suburb_id) : $this->agentSuburb($agency, $agent);
        $ad = AdCampaign::query()->create([
            'agency_id' => $agency->id, 'user_id' => $listing !== null && $listing->lead_agent_id !== null ? $listing->lead_agent_id : $agent->id, 'listing_id' => $listing?->id, 'goal' => $listing !== null ? 'buyers' : 'appraisals',
            'token' => Str::lower(Str::random(24)), 'platforms' => ['meta'], 'budget_cents' => 30000,
            'starts_on' => now('Australia/Sydney')->addDay()->toDateString(), 'ends_on' => now('Australia/Sydney')->addDays(14)->toDateString(),
            'status' => 'draft', 'creative' => [], 'margin_percent' => $this->margin(),
            'audience' => ['radius_km' => 15, 'retarget' => true, 'contacts' => true, 'place' => $suburb !== null ? $suburb->name : '',
                'centre' => $suburb !== null && $suburb->latitude !== null && $suburb->longitude !== null ? ['lat' => (float) $suburb->latitude, 'lng' => (float) $suburb->longitude] : null],
        ]);
        $this->write($ad);
        $this->audit->log('ad.started', $agency, [], ['ad' => $ad->id, 'listing' => $listing?->id], $agent);

        return $ad;
    }

    /** The words (AI, from the listing or agent only) and the images in every size. */
    public function write(AdCampaign $ad): void
    {
        $listing = $ad->listing_id !== null ? Listing::acrossAgencies()->find($ad->listing_id) : $this->showcase($ad);
        $agent = User::query()->find($ad->user_id);
        $copy = $this->copy($ad, $listing, $agent);
        $images = [];
        if ($listing !== null) {
            $data = $this->data->for($listing);
            foreach (self::SIZES as $size) {
                $path = "ads/{$ad->token}/{$size}.jpg";
                $this->store->put($path, $this->images->render($data, $size, $ad->goal === 'buyers' ? 'just_listed' : 'sold'), 'image/jpeg');
                $images[$size] = $path;
            }
        }
        $ad->forceFill(['creative' => [...$copy, 'images' => $images]])->save();
    }

    /**
     * @param  array{budget: int, starts_on: string, ends_on: string, platforms: list<string>, headline: string, text: string, description: string, radius_km: int, retarget: bool, contacts: bool}  $d
     */
    public function update(AdCampaign $ad, array $d): void
    {
        if (! in_array($ad->status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'This ad has already been approved. Pause it to stop it.']);
        }
        $start = Carbon::parse($d['starts_on']);
        $end = Carbon::parse($d['ends_on']);
        $days = (int) $start->diffInDays($end) + 1;
        if ($end->lt($start) || $start->lt(now('Australia/Sydney')->startOfDay())) {
            throw ValidationException::withMessages(['ends_on' => 'Choose dates from today on, ending after they start.']);
        }
        if (AdCampaign::MIN_DAILY_CENTS * count($d['platforms']) > $d['budget'] * 100 / max(1, $days)) {
            throw ValidationException::withMessages(['budget' => 'That’s under $'.(AdCampaign::MIN_DAILY_CENTS / 100).' a day for each platform. Raise the budget or shorten the dates.']);
        }
        $ad->forceFill([
            'budget_cents' => $d['budget'] * 100, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(), 'platforms' => array_values(array_unique($d['platforms'])),
            'creative' => [...$ad->creative, 'headline' => mb_substr(trim($d['headline']), 0, 40), 'text' => mb_substr(trim($d['text']), 0, 500), 'description' => mb_substr(trim($d['description']), 0, 90)],
            'audience' => [...$ad->audience, 'radius_km' => max(15, min(80, $d['radius_km'])), 'retarget' => $d['retarget'], 'contacts' => $d['contacts']],
            'status' => 'draft',
        ])->save();
    }

    /** The agent asks for approval; a principal's own ad is approved as it is sent. */
    public function submit(AdCampaign $ad, User $by): void
    {
        if (! in_array($ad->status, ['draft', 'rejected'], true)) {
            return;
        }
        $tools = app(AgentTools::class);
        $tools->ensure($ad->agency_id, $ad->user_id, 'ads');
        // The agency's monthly budget per agent (Sprint 33.9).
        $limit = $tools->controls($ad->agency_id)->ad_budget_per_agent_cents;
        if ($limit !== null && ! $this->canApprove($by, $ad->agency_id)) {
            $month = $ad->starts_on->copy()->startOfMonth();
            $planned = (int) AdCampaign::query()->where('agency_id', $ad->agency_id)->where('user_id', $ad->user_id)->whereKeyNot($ad->id)
                ->whereIn('status', ['waiting', 'live', 'paused', 'ended'])->whereBetween('starts_on', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->sum('budget_cents');
            if ($planned + $ad->budget_cents > $limit) {
                throw ValidationException::withMessages(['budget' => 'That’s over your $'.number_format($limit / 100).' a month for ads ($'.number_format($planned / 100).' already planned). Lower the budget or ask your principal.']);
            }
        }
        if ($this->canApprove($by, $ad->agency_id)) {
            $this->approve($ad, $by);

            return;
        }
        if (in_array($by->id, $tools->controls($ad->agency_id)->spend_without_approval, true)) {
            $ad->forceFill(['status' => 'live', 'approved_by' => $by->id, 'approved_at' => now(), 'error' => null])->save(); // trusted to spend within their limit
            LaunchAd::dispatch($ad->id);

            return;
        }
        $ad->forceFill(['status' => 'waiting', 'error' => null])->save();
        $principals = User::query()->whereIn('id', DB::table('agency_user')->where('agency_id', $ad->agency_id)->where('status', 'active')
            ->whereIn('role', [AgencyRole::Principal->value, AgencyRole::Admin->value])->select('user_id'))->get();
        Notification::send($principals, new Notifications\AdWaiting($ad, $by));
    }

    public function approve(AdCampaign $ad, User $by): void
    {
        abort_unless($this->canApprove($by, $ad->agency_id), 403);
        if (! in_array($ad->status, ['draft', 'waiting', 'rejected'], true)) {
            return;
        }
        $ad->forceFill(['status' => 'live', 'approved_by' => $by->id, 'approved_at' => now(), 'error' => null])->save();
        $this->audit->log('ad.approved', Agency::query()->find($ad->agency_id), [], ['ad' => $ad->id, 'budget_cents' => $ad->budget_cents], $by);
        LaunchAd::dispatch($ad->id);
    }

    public function reject(AdCampaign $ad, User $by, string $reason): void
    {
        abort_unless($this->canApprove($by, $ad->agency_id), 403);
        $ad->forceFill(['status' => 'rejected', 'error' => mb_substr($reason, 0, 300)])->save();
        User::query()->find($ad->user_id)?->notify(new Notifications\AdSentBack($ad, $reason));
    }

    /** Starts the ad on each platform; in test mode when Soldly's account isn't approved yet. */
    public function launch(AdCampaign $ad): void
    {
        $landing = $this->landingUrl($ad);
        $images = array_map(fn (string $path) => base64_encode((string) $this->store->get($path)), $ad->creative['images'] ?? []);
        $external = $ad->external ?? [];
        $test = true;
        try {
            foreach ($ad->platforms as $key) {
                [$kind, $account] = $this->account($ad->agency_id, $key);
                $platform = $this->platform($key);
                if (! $platform->configured($account) || isset($external[$key])) {
                    continue;
                }
                if ($images === []) {
                    throw new AdsFailed('This ad needs a photo: promote a listing, or sell one first.');
                }
                $external[$key] = $platform->launch($ad, $account, ['landing' => $landing, 'images' => $images, 'emails' => $key === 'meta' && ($ad->audience['contacts'] ?? false) ? $this->emails($ad) : []]);
                $ad->forceFill(['account' => $kind])->save();
                $test = false;
            }
            $ad->forceFill(['external' => $external, 'test_mode' => $test && $external === [], 'status' => 'live', 'error' => null])->save();
        } catch (AdsFailed $e) {
            $ad->forceFill(['external' => $external, 'status' => $external === [] ? 'failed' : 'live', 'error' => $e->getMessage()])->save();
        }
    }

    public function setRunning(AdCampaign $ad, bool $running): void
    {
        foreach (array_keys($ad->external ?? []) as $key) {
            try {
                $this->platform($key)->setRunning($ad, $this->account($ad->agency_id, $key)[1], $running);
            } catch (AdsFailed $e) {
                $ad->forceFill(['error' => $e->getMessage()])->save();
            }
        }
        $ad->forceFill(['status' => $running ? 'live' : 'paused'])->save();
    }

    /** Hourly: figures from the platforms; ads past their end date end. */
    public function sync(): int
    {
        $count = 0;
        foreach (AdCampaign::query()->whereIn('status', ['live', 'paused'])->get() as $ad) {
            $total = ['reach' => 0, 'impressions' => 0, 'clicks' => 0, 'spend_cents' => 0];
            foreach (array_keys($ad->external ?? []) as $key) {
                try {
                    foreach ($this->platform($key)->insights($ad, $this->account($ad->agency_id, $key)[1]) as $k => $v) {
                        $total[$k] += $v;
                    }
                } catch (AdsFailed $e) {
                    $ad->error = $e->getMessage();
                }
            }
            $ended = now('Australia/Sydney')->toDateString() > $ad->ends_on->toDateString();
            $ad->forceFill(['results' => $total, 'synced_at' => now(), 'status' => $ended ? 'ended' : $ad->status])->save();
            $count++;
        }

        return $count;
    }

    /** Monthly: spend since the last charge, plus margin, on each agency's next invoice. */
    public function bill(string $period): int
    {
        $billed = 0;
        foreach (AdCampaign::query()->where('account', 'soldly')->where('test_mode', false)->whereNotNull('results')->get() as $ad) {
            $spent = (int) ($ad->results['spend_cents'] ?? 0);
            $charged = (int) DB::table('ad_charges')->where('ad_campaign_id', $ad->id)->sum('spend_cents');
            $delta = $spent - $charged;
            if ($delta <= 0 || DB::table('ad_charges')->where('ad_campaign_id', $ad->id)->where('period', $period)->exists()) {
                continue;
            }
            $margin = $ad->chargeCents($delta) - $delta;
            $agency = Agency::query()->find($ad->agency_id);
            $item = null;
            if ($agency === null || $agency->stripe_customer_id === null || ! app(StripeClient::class)->configured()) {
                continue; // charged once billing is set up for the agency
            }

            $item = app(StripeClient::class)->post('/v1/invoiceitems', ['customer' => $agency->stripe_customer_id, 'amount' => $delta + $margin, 'currency' => 'aud',
                'description' => 'Ads ('.$period.'): '.($ad->creative['headline'] ?? 'ad '.$ad->id).' – $'.number_format($delta / 100, 2).' spend + '.$ad->margin_percent.'%'], idempotencyKey: "soldly-ads-{$ad->id}-{$period}")['id'] ?? null;

            DB::table('ad_charges')->insert(['ad_campaign_id' => $ad->id, 'agency_id' => $ad->agency_id, 'period' => $period, 'spend_cents' => $delta, 'margin_cents' => $margin,
                'stripe_invoice_item' => is_string($item) ? $item : null, 'created_at' => now(), 'updated_at' => now()]);
            $billed++;
        }

        return $billed;
    }

    /** Someone arrived from the ad: count them and remember the ad for an enquiry or booking. */
    public function landed(string $token): ?AdCampaign
    {
        $ad = AdCampaign::query()->where('token', $token)->first();
        if ($ad === null) {
            return null;
        }
        $ad->increment('landed');
        if (request()->hasSession()) {
            request()->session()->put('ad_ref', $ad->id);
        }

        return $ad;
    }

    /** An enquiry or booking in this visit came from an ad. */
    public static function credit(int $agencyId, string $what): void
    {
        $id = request()->hasSession() ? request()->session()->get('ad_ref') : null;
        if (is_int($id)) {
            AdCampaign::query()->whereKey($id)->where('agency_id', $agencyId)->increment($what === 'booking' ? 'bookings' : 'enquiries');
        }
    }

    /** Where the ad goes: the listing, or the agent's booking page. */
    public function destination(AdCampaign $ad): string
    {
        $storefront = Storefront::query()->where('agency_id', $ad->agency_id)->first();
        if ($storefront === null) {
            return url('/');
        }
        if ($ad->listing_id !== null && ($listing = Listing::acrossAgencies()->find($ad->listing_id)) !== null) {
            return $storefront->url(app(PublicListings::class)->path($listing));
        }
        $site = AgentSite::query()->where('agency_id', $ad->agency_id)->where('user_id', $ad->user_id)->first();

        return $storefront->url($site !== null ? $site->path().'/book' : '/estimate');
    }

    public function landingUrl(AdCampaign $ad): string
    {
        $storefront = Storefront::query()->where('agency_id', $ad->agency_id)->first();

        return $storefront !== null ? $storefront->url('/go/'.$ad->token) : url('/go/'.$ad->token);
    }

    /**
     * Results for one listing, for its page and the vendor report.
     *
     * @return array{ads: int, reach: int, clicks: int, landed: int, enquiries: int, bookings: int, spend_cents: int, cost_per_enquiry_cents: int|null}|null
     */
    public function forListing(int $listingId): ?array
    {
        $ads = AdCampaign::query()->where('listing_id', $listingId)->whereIn('status', ['live', 'paused', 'ended'])->get();
        if ($ads->isEmpty()) {
            return null;
        }
        $sum = fn (string $k): int => (int) $ads->sum(fn (AdCampaign $a) => (int) ($a->results[$k] ?? 0));
        $enquiries = (int) $ads->sum('enquiries');
        $charged = (int) $ads->sum(fn (AdCampaign $a) => $a->chargeCents((int) ($a->results['spend_cents'] ?? 0)));

        return ['ads' => $ads->count(), 'reach' => $sum('reach'), 'clicks' => $sum('clicks'), 'landed' => (int) $ads->sum('landed'), 'enquiries' => $enquiries,
            'bookings' => (int) $ads->sum('bookings'), 'spend_cents' => $charged, 'cost_per_enquiry_cents' => $enquiries > 0 && $charged > 0 ? intdiv($charged, $enquiries) : null];
    }

    public function margin(): float
    {
        return (float) $this->settings->get('ads.margin_percent', config('ads.margin_percent', 15));
    }

    /** @return list<string> consenting contacts' emails, normalised for hashing */
    private function emails(AdCampaign $ad): array
    {
        return array_values(Contact::query()->where('agency_id', $ad->agency_id)->whereNull('merged_into_id')->whereNull('opted_out_at')->whereNotNull('email')
            ->whereHas('consents', fn (Builder $q) => $q->where('purpose', 'marketing')->whereNull('withdrawn_at'))
            ->when($ad->goal === 'appraisals', fn (Builder $q) => $q->where('agent_id', $ad->user_id))
            ->limit(10000)->pluck('email')->map(fn ($e): string => strtolower(trim((string) $e)))->unique()->values()->all());
    }

    /**
     * @return array{headline: string, text: string, description: string, long_headline: string}
     */
    private function copy(AdCampaign $ad, ?Listing $listing, ?User $agent): array
    {
        $l = $listing !== null ? $this->data->for($listing)['listing'] : null;
        $place = (string) ($ad->audience['place'] ?? '');
        $plain = $ad->goal === 'buyers' && $l !== null
            ? ['headline' => mb_substr($l['headline'], 0, 40), 'text' => trim($l['headline'].' in '.$l['suburb'].'. '.implode(' · ', $l['facts']).'. '.$l['price'].'. See every photo and book an inspection.'),
                'description' => mb_substr($l['price'], 0, 90), 'long_headline' => mb_substr($l['headline'].' in '.$l['suburb'], 0, 90)]
            : ['headline' => mb_substr('Selling in '.($place !== '' ? $place : 'your area').'?', 0, 40), 'text' => 'Find out what your home is worth. Book a free appraisal with '.($agent !== null ? $agent->name : 'a local agent').'.',
                'description' => 'Free appraisal, no obligation', 'long_headline' => mb_substr('Free home appraisal'.($place !== '' ? ' in '.$place : '').($agent !== null ? ' with '.$agent->name : ''), 0, 90)];
        $ai = app(AiClient::class);
        if (! $ai->available()) {
            return $plain;
        }
        try {
            $facts = $ad->goal === 'buyers' && $l !== null
                ? 'Goal: more buyers for a listing. Headline: '.$l['headline'].'. Suburb: '.$l['suburb'].'. Facts: '.implode(', ', $l['facts']).'. Price shown: '.$l['price'].'.'
                : 'Goal: more appraisal requests for the agent. Agent: '.($agent !== null ? $agent->name : 'the agent').'. Area: '.$place.'.';
            $json = $ai->complete((string) config('ai.models.writer'), trim('You write a paid social and display ad for an Australian real estate agency. Reply with JSON only: '
                .'{"headline": up to 40 characters, "text": 1 to 2 short sentences, up to 125 characters, "description": up to 30 characters, "long_headline": up to 90 characters}. '
                .'Plain Australian English, no emojis, no ALL CAPS. Use only the facts given; never invent features or prices; never state a price other than the one given; '
                .'don\'t describe who the home suits (no mention of families, ages or any group of people). '.$this->brands->resolve(Agency::query()->find($ad->agency_id))->voice()),
                [['type' => 'text', 'text' => $facts]], 300)->json();
            $pick = fn (string $k, int $max): string => is_string($json[$k] ?? null) && trim($json[$k]) !== '' ? mb_substr(trim($json[$k]), 0, $max) : $plain[$k];

            return ['headline' => $pick('headline', 40), 'text' => $pick('text', 500), 'description' => $pick('description', 90), 'long_headline' => $pick('long_headline', 90)];
        } catch (Throwable $e) {
            report($e);

            return $plain;
        }
    }

    /** For an agent's appraisal ad: the photo of their latest sale. */
    private function showcase(AdCampaign $ad): ?Listing
    {
        return Listing::acrossAgencies()->where('agency_id', $ad->agency_id)->where('lead_agent_id', $ad->user_id)->where('status', ListingStatus::Sold->value)
            ->whereHas('media')->latest('sold_at')->first();
    }

    private function agentSuburb(Agency $agency, User $agent): ?Suburb
    {
        $id = DB::table('listings')->where('agency_id', $agency->id)->where('lead_agent_id', $agent->id)->whereNotNull('suburb_id')->selectRaw('suburb_id, count(*) as n')
            ->groupBy('suburb_id')->orderByDesc('n')->value('suburb_id');

        return $id !== null ? Suburb::query()->find((int) $id) : null;
    }
}
