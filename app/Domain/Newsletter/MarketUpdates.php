<?php

namespace App\Domain\Newsletter;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Ai\AiClient;
use App\Domain\Brand\BrandKits;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Marketing\Seo\SuburbPages;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The monthly market update (Sprint 33.5): sent automatically from each agent to the people they
 * look after, with their new and sold listings, suburb prices from Soldly's data and one short
 * article. The agency approves the template once; after that it goes each month by itself.
 */
class MarketUpdates
{
    public function __construct(private readonly Newsletters $newsletters, private readonly SuburbPages $suburbs, private readonly BrandKits $brands, private readonly AuditLogger $audit) {}

    public function settings(Agency $agency): NewsletterSetting
    {
        $setting = NewsletterSetting::query()->firstOrCreate(['agency_id' => $agency->id], ['intro' => NewsletterSetting::DEFAULT_INTRO]);

        return $setting->wasRecentlyCreated ? $setting->refresh() : $setting;
    }

    /**
     * Saving changed wording sends the template back for approval (unless a principal saves it).
     *
     * @param  array{market_update: bool, day_of_month: int, intro: string, sections: array<string, bool>}  $data
     */
    public function save(Agency $agency, User $by, array $data, bool $approve): NewsletterSetting
    {
        $setting = $this->settings($agency);
        $setting->fill(['market_update' => $data['market_update'], 'day_of_month' => max(1, min(28, $data['day_of_month'])), 'intro' => mb_substr(trim($data['intro']), 0, 2000),
            'sections' => array_map(fn ($v) => (bool) $v, array_intersect_key($data['sections'], NewsletterSetting::SECTIONS))]);
        if ($approve) {
            $setting->forceFill(['approved_at' => now(), 'approved_by' => $by->id]);
        } elseif ($setting->isDirty(['intro', 'sections'])) {
            $setting->forceFill(['approved_at' => null, 'approved_by' => null]);
        }
        $setting->save();
        $this->audit->log('market_update.settings', $agency, [], ['on' => $setting->market_update, 'approved' => $setting->approved_at !== null], $by);

        return $setting;
    }

    /** Daily: on each agency's day, build and send last month's update from every agent. */
    public function monthly(): int
    {
        $today = now('Australia/Sydney');
        $sent = 0;
        foreach (NewsletterSetting::query()->where('market_update', true)->whereNotNull('approved_at')->where('day_of_month', '<=', $today->day)->get() as $setting) {
            $agency = Agency::query()->find($setting->agency_id);
            if ($agency === null) {
                continue;
            }
            $period = $today->copy()->subMonthNoOverflow()->format('Y-m');
            $agents = DB::table('agency_user')->where('agency_id', $agency->id)->where('status', 'active')->whereIn('role', [AgencyRole::Agent->value, AgencyRole::Principal->value])->pluck('user_id');
            foreach (User::query()->whereIn('id', $agents)->get()->filter(fn (User $u) => app(AgentTools::class)->enabled($agency->id, $u->id, 'newsletters')) as $agent) {
                if (Newsletter::query()->where('agency_id', $agency->id)->where('user_id', $agent->id)->where('kind', 'market_update')->where('period', $period)->exists()) {
                    continue;
                }
                $newsletter = $this->build($agency, $agent, $period, $setting);
                if ($this->newsletters->audience($newsletter)->exists()) {
                    $this->newsletters->send($newsletter, $agent);
                    $sent++;
                } else {
                    $newsletter->forceFill(['status' => 'cancelled'])->save(); // nobody to send to; kept so we don't build it again
                }
            }
        }

        return $sent;
    }

    /** Last month's update for one agent, as a newsletter ready to send. */
    public function build(Agency $agency, User $agent, string $period, ?NewsletterSetting $setting = null, bool $save = true, bool $ai = true): Newsletter
    {
        $setting ??= $this->settings($agency);
        $on = $setting->sectionsOn();
        $start = Carbon::createFromFormat('Y-m-d H:i', $period.'-01 00:00', 'Australia/Sydney') ?: now('Australia/Sydney')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $month = $start->format('F');
        $blocks = [['type' => 'text', 'text' => (string) ($setting->intro ?? NewsletterSetting::DEFAULT_INTRO)]];

        $mine = DB::table('listings')->where('agency_id', $agency->id)->where('lead_agent_id', $agent->id)->whereNull('deleted_at');
        if ($on['listed']) {
            $ids = (clone $mine)->whereBetween('listed_at', [$start->copy()->utc(), $end->copy()->utc()])->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])->orderByDesc('listed_at')->limit(4)->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($ids !== []) {
                $blocks[] = ['type' => 'listings', 'title' => 'New this month', 'ids' => $ids];
            }
        }
        if ($on['sold']) {
            $ids = (clone $mine)->whereBetween('sold_at', [$start->copy()->utc(), $end->copy()->utc()])->where('status', ListingStatus::Sold->value)->orderByDesc('sold_at')->limit(4)->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($ids !== []) {
                $blocks[] = ['type' => 'listings', 'title' => 'Sold in '.$month, 'ids' => $ids];
            }
        }
        $rows = $on['market'] ? $this->marketRows($agency, $agent) : [];
        if ($rows !== []) {
            $blocks[] = ['type' => 'market', 'title' => 'Prices in your area', 'rows' => $rows];
        }
        if ($on['article']) {
            $blocks[] = ['type' => 'article', 'title' => 'This month', 'text' => $this->article($agency, $month, $rows, $ai)];
        }
        $blocks[] = ['type' => 'button', 'label' => 'What’s my home worth?', 'url' => $this->estimateUrl($agency)];
        $blocks = array_values(array_filter($blocks, fn (array $b) => $b['type'] !== 'button' || $b['url'] !== ''));

        $newsletter = new Newsletter(['agency_id' => $agency->id, 'user_id' => $agent->id, 'created_by' => null, 'kind' => 'market_update', 'period' => $period,
            'subject' => 'Your '.$month.' property update', 'blocks' => $blocks, 'audience' => ['groups' => array_keys(Newsletter::GROUPS), 'tag' => null, 'everyone' => false], 'status' => 'draft']);
        if ($save) {
            $newsletter->save();
        }

        return $newsletter;
    }

    /**
     * Median prices in the suburbs where the agent works (their listings in the last year).
     *
     * @return list<array{suburb: string, type: string, median: string, sales: string, source: string}>
     */
    public function marketRows(Agency $agency, User $agent): array
    {
        $suburbIds = DB::table('listings')->where('agency_id', $agency->id)->where('lead_agent_id', $agent->id)->whereNotNull('suburb_id')->where('created_at', '>=', now()->subYear())
            ->selectRaw('suburb_id, count(*) as n')->groupBy('suburb_id')->orderByDesc('n')->limit(3)->pluck('suburb_id');
        $rows = [];
        foreach (Suburb::query()->whereIn('id', $suburbIds)->get() as $suburb) {
            foreach (['house' => 'Houses', 'unit' => 'Units'] as $type => $label) {
                $median = $this->suburbs->latestMedian($suburb, $type);
                if ($median !== null) {
                    $rows[] = ['suburb' => $suburb->name, 'type' => $label, 'median' => '$'.number_format($median->median_price), 'sales' => $median->sales_count !== null ? (string) $median->sales_count : '',
                        'source' => 'Medians from published sales data to '.$median->period_end->format('F Y').'.'];
                }
            }
        }

        return $rows;
    }

    /**
     * One short article for the month, drafted by AI from the figures only; a plain fallback when
     * AI is off or fails.
     *
     * @param  list<array{suburb: string, type: string, median: string, sales: string, source: string}>  $rows
     */
    private function article(Agency $agency, string $month, array $rows, bool $ai = true): string
    {
        $plain = "Every month brings a different mix of buyers and homes. If you’re thinking about selling, the best time to plan is a few months ahead: a quick chat about timing, presentation and price costs nothing.\n\nAnd if you’re buying, ask about homes before they reach the big portals.";
        $client = app(AiClient::class);
        if (! $ai || ! $client->available()) {
            return $plain; // previews don't call the AI; each month's article is drafted when it is built
        }
        try {
            $facts = 'Month: '.$month.'. '.($rows !== [] ? 'Medians: '.implode('; ', array_map(fn (array $r) => "{$r['suburb']} {$r['type']} {$r['median']}", $rows)).'.' : 'No suburb figures this month.');
            $text = trim($client->complete((string) config('ai.models.writer'), trim('You write a short article (90 to 140 words, two short paragraphs, plain Australian English, no headings, no emojis) for a real estate agent\'s monthly email to local homeowners and buyers. Use only the figures given; never invent prices, rates, statistics or forecasts; give no financial advice. '.$this->brands->resolve($agency)->voice()),
                [['type' => 'text', 'text' => $facts]], 400)->text);

            return $text !== '' && mb_strlen($text) <= 2000 ? $text : $plain;
        } catch (Throwable) {
            return $plain;
        }
    }

    private function estimateUrl(Agency $agency): string
    {
        $storefront = Storefront::query()->where('agency_id', $agency->id)->first();

        return $storefront !== null && $storefront->isActive() ? $storefront->url('/estimate') : '';
    }
}
