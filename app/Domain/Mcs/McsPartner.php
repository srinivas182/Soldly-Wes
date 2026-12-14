<?php

namespace App\Domain\Mcs;

use App\Domain\Ai\AiClient;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The MCS partner card (Sprint 35.3): a slide-in invitation to Mayura Consultancy Services for
 * ideas and technology outside real estate, never anything Soldly sells. It shows at most once a
 * period per person, never in their first days, never on go-live, billing or checkout pages, and
 * "Don't show me MCS again" is final. Nothing about anyone goes to MCS unless they tick to share
 * their name and email, or book.
 */
class McsPartner
{
    /** What MCS content never offers, because Soldly sells it (owner and Wes, 14 December 2026). HQ can add more. */
    public const BANNED = [
        'real estate', 'real-estate', 'realestate', 'property', 'properties', 'listing', 'listings', 'crm', 'agency website', 'agent website',
        'website for agents', 'portal', 'realtor', 'conveyanc', 'rental', 'tenant', 'landlord', 'vendor', 'open home', 'auction', 'appraisal',
        'property data', 'lead generation for agents', 'buyer leads', 'seller leads', 'fsbo', 'private sale', 'soldsolo', 'soldly',
    ];

    /** Pages the card never shows on. */
    public const NEVER_ON = ['/agency/move', '/agency/billing', '/agent/billing', '/checkout', '/agency/setup', '/agency/move/import'];

    public const DEFAULTS = [
        'enabled' => false,
        'website' => 'https://www.mayuraconsultancy.com',
        'booking_url' => '',
        'promise' => 'Free first call. Fixed quote before you commit. Pay only for stages you approve.',
        'about' => 'Mayura Consultancy Services (MCS) is the technology team that built {brand}. We design and build apps, SaaS platforms, AI and automation for businesses in any industry.',
        'case_studies' => '',
        'cadence_days' => 21,
        'quiet_days' => 7,
        'weekly_rate_low' => 2500,
        'weekly_rate_high' => 4500,
        'banned_extra' => '',
        'ab_min_shown' => 200, // each version must be shown this often before an A/B test is decided (Sprint 35.5)
    ];

    public function __construct(private readonly Settings $settings, private readonly AiClient $ai, private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $out = [];
        foreach (self::DEFAULTS as $key => $default) {
            $out[$key] = $this->settings->get('mcs.'.$key, is_string($default) ? Brand::text($default) : $default);
        }
        $out['logo'] = $this->settings->get('mcs.logo');
        $out['logo_dark'] = $this->settings->get('mcs.logo_dark');
        $out['webhook_secret'] = $this->webhookSecret();

        return $out;
    }

    /** @param  array<string, mixed>  $data */
    public function save(array $data, User $by): void
    {
        foreach (self::DEFAULTS as $key => $default) {
            if (array_key_exists($key, $data)) {
                $value = is_bool($default) ? (bool) $data[$key] : (is_int($default) ? (int) $data[$key] : trim((string) $data[$key]));
                $this->settings->set('mcs.'.$key, $value);
            }
        }
        foreach (['logo', 'logo_dark'] as $key) {
            if (array_key_exists($key, $data)) {
                $this->settings->set('mcs.'.$key, $data[$key]);
            }
        }
        $this->audit->log('mcs.settings_changed', $by, [], array_diff_key($data, ['logo' => 1, 'logo_dark' => 1]), $by);
    }

    public function webhookSecret(): string
    {
        $secret = $this->settings->get('mcs.webhook_secret');
        if (! is_string($secret) || strlen($secret) < 32) {
            $secret = Str::random(40);
            $this->settings->set('mcs.webhook_secret', $secret);
        }

        return $secret;
    }

    /**
     * Words in this text that MCS must never offer, because Soldly sells them.
     *
     * @return list<string>
     */
    public function banned(string $text): array
    {
        $extra = array_filter(array_map('trim', explode(',', mb_strtolower((string) $this->settings->get('mcs.banned_extra', '')))));
        $text = ' '.mb_strtolower($text).' ';
        $hits = [];
        foreach ([...self::BANNED, ...$extra] as $word) {
            if (str_contains($text, $word)) {
                $hits[] = $word;
            }
        }

        return array_values(array_unique($hits));
    }

    /** @param  array{headline: string, body: string, cta?: string, angle?: string, active?: bool, ab_against?: int|null}  $data */
    public function saveCard(?McsCard $card, array $data): McsCard
    {
        $hits = $this->banned($data['headline'].' '.$data['body'].' '.($data['cta'] ?? ''));
        if ($hits !== []) {
            throw ValidationException::withMessages(['body' => 'MCS cards can\'t offer what '.Brand::name().' sells. Remove: '.implode(', ', $hits).'.']);
        }
        $card ??= new McsCard;
        $card->fill(['headline' => $data['headline'], 'body' => $data['body'], 'cta' => $data['cta'] ?? 'Book a free call', 'angle' => $data['angle'] ?? 'general', 'active' => $data['active'] ?? true]);
        // A/B (Sprint 35.5): a new version tested against an existing card joins its group and theme.
        $against = isset($data['ab_against']) ? McsCard::query()->find((int) $data['ab_against']) : null;
        if ($against !== null && ! $card->exists) {
            $group = $against->ab_group ?? 'ab'.$against->id;
            $against->forceFill(['ab_group' => $group])->save();
            $card->fill(['ab_group' => $group, 'angle' => $against->angle]);
        }
        $card->save();

        return $card;
    }

    /**
     * The card to show this person on this page now, if any.
     *
     * @return array<string, mixed>|null
     */
    public function cardFor(User $user, string $path): ?array
    {
        $s = $this->settings();
        if (! (bool) $s['enabled'] || $user->mcs_opted_out_at !== null || $user->isPlatformStaff()) {
            return null;
        }
        // Timing (Sprint 35.4): only on their dashboard (the page also waits until they're idle), never at weekends.
        if (! in_array(rtrim($path, '/'), ['/agency', '/agent'], true) || McsResearch::isWeekend()) {
            return null;
        }
        foreach (self::NEVER_ON as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return null;
            }
        }
        if ($user->created_at === null || $user->created_at->gt(now()->subDays((int) $s['quiet_days']))) {
            return null;
        }
        $last = DB::table('mcs_events')->where('user_id', $user->id)->whereIn('event', ['shown', 'later'])->max('created_at');
        if ($last !== null && Carbon::parse((string) $last)->gt(now()->subDays((int) $s['cadence_days']))) {
            return null;
        }
        $tailored = app(McsResearch::class)->cardFor($user);
        if ($tailored !== null) {
            return [...$this->presentText($tailored['headline'], $tailored['body'], 'Book a free call', $s), 'id' => null, 'profile_id' => $tailored['profile_id'], 'angle' => $tailored['angle']];
        }
        $card = $this->nextCard($user);

        return $card === null ? null : $this->present($card, $s);
    }

    /** The active card this person has seen least recently (never seen first). */
    public function nextCard(User $user): ?McsCard
    {
        $seen = DB::table('mcs_events')->where('user_id', $user->id)->where('event', 'shown')->whereNotNull('card_id')
            ->groupBy('card_id')->selectRaw('card_id, max(created_at) as last')->pluck('last', 'card_id');
        $cards = McsCard::query()->where('active', true)->orderBy('id')->get();
        // A/B (Sprint 35.5): each person always sees the same version of a card under test, split evenly.
        $cards = $cards->groupBy(fn (McsCard $c) => $c->ab_group ?? 'card'.$c->id)
            ->map(fn ($versions) => $versions->values()->get($user->id % $versions->count()))->filter()->values();

        return $cards->sortBy(fn (McsCard $c) => $seen->has($c->id) ? (string) $seen[$c->id] : '0')->first();
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    public function present(McsCard $card, array $s): array
    {
        return [...$this->presentText($card->headline, $card->body, $card->cta, $s), 'id' => $card->id, 'profile_id' => null, 'angle' => $card->angle];
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    private function presentText(string $headline, string $body, string $cta, array $s): array
    {
        return ['headline' => $headline, 'body' => $body, 'cta' => $cta, 'promise' => $s['promise'], 'website' => $s['website'],
            'logo' => is_string($s['logo']) && $s['logo'] !== '' ? $s['logo'] : null, 'logo_dark' => is_string($s['logo_dark']) && $s['logo_dark'] !== '' ? $s['logo_dark'] : null];
    }

    /** @param  array<string, mixed>  $meta */
    public function record(User $user, ?int $agencyId, string $event, ?int $cardId = null, array $meta = [], ?int $profileId = null): void
    {
        $angle = $profileId !== null ? DB::table('mcs_profiles')->where('id', $profileId)->where('user_id', $user->id)->value('angle')
            : ($cardId !== null ? DB::table('mcs_cards')->where('id', $cardId)->value('angle') : null);
        DB::table('mcs_events')->insert(['user_id' => $user->id, 'agency_id' => $agencyId, 'card_id' => $cardId, 'event' => $event,
            'meta' => $meta === [] ? null : json_encode($meta), 'created_at' => now(), 'angle' => is_string($angle) ? $angle : null,
            'profile_id' => $profileId !== null && is_string($angle) ? $profileId : null]);
        if ($event === 'never') {
            $user->forceFill(['mcs_opted_out_at' => now()])->save();
        }
    }

    /** The booking link, with the person's name and email only when they ticked to share them. */
    public function bookingUrl(User $user, bool $share, ?string $ref = null): ?string
    {
        $url = trim((string) $this->settings->get('mcs.booking_url', ''));
        if ($url === '' || ! str_starts_with($url, 'https://')) {
            return null;
        }
        $query = array_filter([
            'name' => $share ? $user->name : null,
            'email' => $share ? $user->email : null,
            'utm_source' => 'soldsolo',
            'utm_medium' => 'backoffice',
            'utm_content' => $ref,
        ]);

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query);
    }

    /** The booking link for someone not signed in, e.g. a Bespoke plan's "Book a call" (Sprint 35.7). */
    public function publicBookingUrl(string $from): ?string
    {
        $url = trim((string) $this->settings->get('mcs.booking_url', ''));
        if ($url === '' || ! str_starts_with($url, 'https://')) {
            return null;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query(['utm_source' => 'soldsolo', 'utm_medium' => $from]);
    }

    /** Their personal Recommend MCS code. */
    public function refFor(User $user): string
    {
        if ($user->mcs_ref === null) {
            do {
                $ref = Str::lower(Str::random(8));
            } while (User::query()->where('mcs_ref', $ref)->exists());
            $user->forceFill(['mcs_ref' => $ref])->save();
        }

        return (string) $user->mcs_ref;
    }

    /**
     * A booking from Calendly or GoHighLevel: mark the person as booked, and credit whoever
     * recommended MCS to them.
     *
     * @param  array<string, mixed>  $payload
     */
    public function booked(array $payload): void
    {
        $email = mb_strtolower((string) (data_get($payload, 'payload.email') ?? data_get($payload, 'email') ?? data_get($payload, 'contact.email') ?? ''));
        $ref = (string) (data_get($payload, 'payload.tracking.utm_content') ?? data_get($payload, 'utm_content') ?? data_get($payload, 'contact.attributionSource.utmContent') ?? '');
        $user = $email !== '' ? User::query()->where('email', $email)->first() : null;
        if ($user !== null) {
            // Credit the card they clicked "Book" on in the last 30 days, so results show what worked (Sprint 35.5).
            $click = DB::table('mcs_events')->where('user_id', $user->id)->where('event', 'book_clicked')->where('created_at', '>=', now()->subDays(30))->latest('id')->first();
            DB::table('mcs_events')->insert(['user_id' => $user->id, 'agency_id' => $click->agency_id ?? null, 'card_id' => $click->card_id ?? null, 'event' => 'booked', 'meta' => null,
                'created_at' => now(), 'angle' => $click->angle ?? null, 'profile_id' => $click->profile_id ?? null]);
        }
        $referrer = $ref !== '' ? User::query()->where('mcs_ref', $ref)->first() : null;
        if ($referrer !== null && $referrer->id !== $user?->id) {
            DB::table('mcs_events')->insert(['user_id' => $referrer->id, 'agency_id' => null, 'card_id' => null, 'event' => 'referral_booked',
                'meta' => json_encode(['email_domain' => $email !== '' ? Str::after($email, '@') : null]), 'created_at' => now()]);
        }
    }

    /**
     * Idea check: a one-page snapshot of what an idea would take, with a time and cost range worked
     * out from the weekly rates HQ sets (never a price the AI makes up). Real-estate technology is
     * refused, because Soldly sells it.
     *
     * @return array{status: string, result: array<string, mixed>|null, message: string|null}
     */
    public function ideaCheck(User $user, string $idea): array
    {
        $idea = trim(mb_substr($idea, 0, 1500));
        $hits = $this->banned($idea);
        if ($hits !== []) {
            DB::table('mcs_idea_checks')->insert(['user_id' => $user->id, 'idea' => $idea, 'result' => null, 'status' => 'blocked', 'created_at' => now(), 'updated_at' => now()]);

            return ['status' => 'blocked', 'result' => null, 'message' => 'For anything to do with real estate, '.Brand::name().' already has you covered. Idea check is for ideas in other areas of your life or business.'];
        }
        if (DB::table('mcs_idea_checks')->where('user_id', $user->id)->where('created_at', '>=', now()->subDay())->count() >= 5) {
            throw ValidationException::withMessages(['idea' => 'You\'ve done 5 idea checks today. Try again tomorrow, or book a free call.']);
        }
        if (! $this->ai->available()) {
            return ['status' => 'failed', 'result' => null, 'message' => 'Idea check isn\'t available right now. Book a free call and we\'ll talk it through.'];
        }
        try {
            $answer = $this->ai->complete((string) config('ai.models.checker'),
                'You help a technology company scope a client\'s idea. Write in plain Australian English for a non-technical business owner. '
                .'Answer with JSON only: {"summary": "two sentences", "what_it_needs": ["up to 6 short points"], "stages": [{"name": "short", "weeks": number}], '
                .'"questions": ["up to 3 questions to answer on a call"]}. Weeks are whole numbers for a small team. Never mention prices, real estate or property.',
                [['type' => 'text', 'text' => $idea]], 1200)->json();
        } catch (\Throwable $e) {
            Log::info('Idea check unavailable: '.$e->getMessage());

            return ['status' => 'failed', 'result' => null, 'message' => 'Idea check isn\'t available right now. Book a free call and we\'ll talk it through.'];
        }
        $stages = array_values(array_filter(array_map(fn ($s) => is_array($s) ? ['name' => mb_substr((string) ($s['name'] ?? ''), 0, 80), 'weeks' => max(1, min(26, (int) ($s['weeks'] ?? 1)))] : null,
            (array) ($answer['stages'] ?? [])), fn ($s) => $s !== null && $s['name'] !== ''));
        $weeks = array_sum(array_column($stages, 'weeks'));
        $text = json_encode($answer) ?: '';
        if ($stages === [] || $this->banned($text) !== []) {
            return ['status' => 'failed', 'result' => null, 'message' => 'We couldn\'t size that one automatically. Book a free call and we\'ll talk it through.'];
        }
        $s = $this->settings();
        $result = [
            'summary' => mb_substr((string) ($answer['summary'] ?? ''), 0, 400),
            'what_it_needs' => array_slice(array_map(fn ($x) => mb_substr((string) $x, 0, 160), (array) ($answer['what_it_needs'] ?? [])), 0, 6),
            'stages' => array_slice($stages, 0, 8),
            'weeks' => ['low' => (int) round($weeks * 0.8), 'high' => (int) round($weeks * 1.3)],
            'cost' => ['low' => (int) (round($weeks * 0.8 * (int) $s['weekly_rate_low'] / 1000) * 1000), 'high' => (int) (round($weeks * 1.3 * (int) $s['weekly_rate_high'] / 1000) * 1000)],
            'questions' => array_slice(array_map(fn ($x) => mb_substr((string) $x, 0, 160), (array) ($answer['questions'] ?? [])), 0, 3),
        ];
        DB::table('mcs_idea_checks')->insert(['user_id' => $user->id, 'idea' => $idea, 'result' => json_encode($result), 'status' => 'done', 'created_at' => now(), 'updated_at' => now()]);

        return ['status' => 'done', 'result' => $result, 'message' => null];
    }
}
