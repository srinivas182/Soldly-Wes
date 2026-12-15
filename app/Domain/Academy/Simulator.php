<?php

namespace App\Domain\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\CourseScenario;
use App\Domain\Academy\Models\SimSession;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Ai\WordingChecks;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The AI simulator (Sprint 41.3): the agent practises a conversation with an AI vendor, buyer or principal
 * built from an anonymised real listing (suburb, type, rooms, price guide only), then gets a score and
 * three specific things to do better. One session costs 1 AI credit, given back if the AI never answers.
 */
class Simulator
{
    public const MAX_TURNS = 12; // the agent's messages per session

    /** Every scenario (Sprint 42.3: three per course). */
    public const SCENARIOS = SimScenarios::ALL;

    /** Levels in order; each unlocks after two sessions in a row scoring at least UNLOCK_SCORE on the one before. */
    public const LEVELS = ['easy', 'realistic', 'tough'];

    public const UNLOCK_SCORE = 75;

    public const DIFFICULTIES = [
        'easy' => 'Be friendly and open. Raise one mild concern.',
        'realistic' => 'Behave like a typical person in this situation: polite, a little cautious, with two or three real concerns.',
        'tough' => 'Be sceptical and push back firmly on weak answers, but stay civil. Raise several concerns and don\'t be won over easily.',
    ];

    private const PLAY_RULES = <<<'TXT'
You are role-playing with an Australian real estate agent who is practising on {brand}'s Academy. Stay in character as the {role} the whole time.

Who you are: {who}. Your first name is {name}.
The situation: {brief}
How to behave: {mood}
The property: {example}

Rules:
1. Reply with your next spoken line only: 1 to 4 sentences, natural Australian English, no lists, no stage directions.
2. Never say you are an AI and never coach the agent during the role-play.
3. You may give yourself a first name. Don't invent street addresses, phone numbers or email addresses.
4. Don't agree to anything just to be nice: react to what the agent actually says.
5. If the agent clearly wraps up the conversation, reply with a natural closing line.
TXT;

    private const SCORE_RULES = <<<'TXT'
You coach Australian real estate agents on {brand}'s Academy. Score this practice role-play honestly.

The scenario: {label}. The AI played the {role}: {brief}

Score each area from 0 to 20: rapport, discovery (questions and listening), value (evidence and clear reasons), objections (handling concerns honestly), closing (agreeing a clear next step). The total is the sum (0 to 100). A short or one-sided conversation scores low.
Never praise misleading statements, pressure or invented facts: they lose points.

Reply with JSON only:
{"scores": {"rapport": 0, "discovery": 0, "value": 0, "objections": 0, "closing": 0}, "went_well": ["...", "..."], "do_better": ["...", "...", "..."], "try_saying": "one better line the agent could have used"}
TXT;

    public function __construct(private readonly AiClient $ai, private readonly AiCredits $credits) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /** @throws ValidationException */
    public function start(User $user, int $agencyId, string $scenario, string $difficulty): SimSession
    {
        if (self::scenario($scenario, $agencyId) === null || ! isset(self::DIFFICULTIES[$difficulty])) {
            throw ValidationException::withMessages(['scenario' => 'Choose a scenario.']);
        }
        if (! in_array($difficulty, $this->unlocked($user, $scenario), true)) {
            throw ValidationException::withMessages(['difficulty' => 'Score '.self::UNLOCK_SCORE.' or more twice in a row on the level before to unlock this one.']);
        }
        if (! $this->ai->available()) {
            throw ValidationException::withMessages(['practice' => 'Practice isn’t available right now. Please try again later.']);
        }
        $this->credits->ensure($agencyId, 'Practice', 'practice');

        $session = SimSession::query()->create([
            'agency_id' => $agencyId, 'user_id' => $user->id, 'scenario' => $scenario, 'difficulty' => $difficulty,
            'persona' => ['role' => self::scenarioOrFail($scenario)['role'], 'example' => $this->example($agencyId), ...$this->person($user, $scenario)], 'turns' => [],
        ]);
        if (! $this->credits->spend($agencyId, 'academy_simulator', $user->id, $this->reference($session))) {
            $session->delete();
            throw ValidationException::withMessages(['practice' => 'Practice needs AI credits, and your agency has used this month’s. Your principal can top up on the AI credits page, or they renew on the 1st.']);
        }

        try {
            $opening = $this->say($session, 'Start the conversation with your first line, as the '.$session->persona['role'].' would when the agent arrives or calls.');
        } catch (AiException) {
            $this->credits->giveBack($agencyId, $this->reference($session));
            $session->forceFill(['status' => 'failed'])->save();
            throw ValidationException::withMessages(['practice' => 'The AI didn’t answer, so no credit was used. Please try again.']);
        }
        $session->forceFill(['turns' => [['who' => 'ai', 'text' => $opening]]])->save();

        return $session;
    }

    /** The agent says something; the AI answers in character. At the turn limit the session is scored. */
    public function reply(SimSession $session, string $text): SimSession
    {
        if ($session->status !== 'active') {
            throw ValidationException::withMessages(['text' => 'This practice has finished. Start a new one.']);
        }
        $text = Str::limit(trim($text), 1000, '');
        $turns = [...$session->turns, ['who' => 'agent', 'text' => $text]];
        $session->turns = $turns;

        try {
            $answer = $this->say($session, 'Reply as the '.$session->persona['role'].' with your next line.');
        } catch (AiException) {
            throw ValidationException::withMessages(['text' => 'The AI didn’t answer. Send your line again.']);
        }
        $session->forceFill(['turns' => [...$turns, ['who' => 'ai', 'text' => $answer]]])->save();

        return $session->agentTurns() >= self::MAX_TURNS ? $this->finish($session) : $session;
    }

    /** Score the conversation. If the AI can't score it, the session stays open to try again. */
    public function finish(SimSession $session): SimSession
    {
        if ($session->status === 'finished') {
            return $session;
        }
        if ($session->agentTurns() === 0) {
            $session->forceFill(['status' => 'finished', 'score' => 0, 'feedback' => ['do_better' => ['Say something to the '.$session->persona['role'].' before ending the practice.']], 'finished_at' => now()])->save();

            return $session;
        }
        $s = self::scenarioOrFail($session->scenario);
        $rules = strtr(Brand::text(self::SCORE_RULES), ['{label}' => $s['label'], '{role}' => $s['role'], '{brief}' => $s['brief']]);
        try {
            $json = $this->ai->complete((string) config('ai.models.writer'), $rules, [['type' => 'text', 'text' => "The conversation:\n".$this->transcript($session)]], 1200)->json();
        } catch (AiException) {
            throw ValidationException::withMessages(['practice' => 'The AI couldn’t score this yet. Please try again.']);
        }
        $areas = ['rapport', 'discovery', 'value', 'objections', 'closing'];
        $scores = [];
        foreach ($areas as $a) {
            $v = $json['scores'][$a] ?? null;
            $scores[$a] = max(0, min(20, is_numeric($v) ? (int) $v : 0));
        }
        $list = fn (mixed $l, int $n) => array_values(array_slice(array_filter(array_map(fn ($x) => is_string($x) ? Str::limit(Str::squish($x), 300, '') : '', is_array($l) ? $l : []), fn (string $x) => $x !== ''), 0, $n));
        $session->forceFill([
            'status' => 'finished',
            'score' => array_sum($scores),
            'feedback' => ['scores' => $scores, 'went_well' => $list($json['went_well'] ?? null, 3), 'do_better' => $list($json['do_better'] ?? null, 3),
                'try_saying' => is_string($json['try_saying'] ?? null) ? Str::limit(Str::squish($json['try_saying']), 300, '') : null],
            'finished_at' => now(),
        ])->save();

        return $session;
    }

    /**
     * An anonymised example from the agency's own listings, else any live listing, else a typical home.
     *
     * @return array<string, mixed>
     */
    public function example(int $agencyId): array
    {
        $pick = fn ($q) => $q->whereIn('status', [ListingStatus::Active, ListingStatus::UnderOffer, ListingStatus::Sold])->whereNotNull('suburb_name')->inRandomOrder()->first();
        $listing = $pick(Listing::query()->where('agency_id', $agencyId)) ?? $pick(Listing::query());
        if (! $listing instanceof Listing) {
            return ['suburb' => 'a middle-ring suburb', 'state' => 'NSW', 'type' => 'house', 'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'price_guide' => 'about the local median'];
        }
        $guide = match (true) {
            $listing->price_min !== null && $listing->price_max !== null && $listing->price_max > $listing->price_min => '$'.number_format($listing->price_min).' to $'.number_format($listing->price_max),
            $listing->price_min !== null => 'about $'.number_format($listing->price_min),
            default => 'about the local median',
        };

        return ['suburb' => $listing->suburb_name, 'state' => $listing->state, 'type' => Str::lower(str_replace('_', ' ', $listing->property_type)),
            'bedrooms' => $listing->bedrooms, 'bathrooms' => $listing->bathrooms, 'car_spaces' => $listing->car_spaces, 'price_guide' => $guide];
    }

    /**
     * Every scenario this agency's people can practise: the starter ones plus those of published courses they can
     * see (HQ's and their agency's own; Sprint 42.4).
     *
     * @return array<string, array{course: string, label: string, role: string, blurb: string, brief: string}>
     */
    public static function catalogue(?int $agencyId): array
    {
        $out = self::SCENARIOS;
        foreach (CourseScenario::query()->whereHas('course', fn ($q) => $q->visibleTo($agencyId))->with('course:id,slug,starter_key')->orderBy('course_id')->orderBy('position')->get() as $c) {
            $out[$c->key()] = ['course' => $c->course->starter_key ?? 'course-'.$c->course_id, 'label' => $c->label, 'role' => $c->role, 'blurb' => $c->blurb, 'brief' => $c->brief];
        }

        return $out;
    }

    /**
     * One scenario by key; a course scenario only when its course is visible to this agency.
     *
     * @return array{course: string, label: string, role: string, blurb: string, brief: string}|null
     */
    public static function scenario(string $key, ?int $agencyId = null, bool $checkVisible = true): ?array
    {
        if (isset(self::SCENARIOS[$key])) {
            return self::SCENARIOS[$key];
        }
        if (preg_match('/^c(\d+)$/', $key, $m) !== 1) {
            return null;
        }
        $c = CourseScenario::query()->with('course')->find((int) $m[1]);
        if ($c === null || ($checkVisible && ! Course::query()->visibleTo($agencyId)->whereKey($c->course_id)->exists())) {
            return null;
        }

        return ['course' => $c->course->starter_key ?? 'course-'.$c->course_id, 'label' => $c->label, 'role' => $c->role, 'blurb' => $c->blurb, 'brief' => $c->brief];
    }

    /** @return array{course: string, label: string, role: string, blurb: string, brief: string} */
    private static function scenarioOrFail(string $key): array
    {
        return self::scenario($key, null, false) ?? ['course' => '', 'label' => 'Practice', 'role' => 'vendor', 'blurb' => '', 'brief' => 'You are a homeowner talking to a real estate agent.'];
    }

    /**
     * Levels this person may choose for a scenario (Sprint 42.3).
     *
     * @return list<string>
     */
    public function unlocked(User $user, string $scenario): array
    {
        $open = [self::LEVELS[0]];
        foreach (array_slice(self::LEVELS, 0, -1) as $i => $level) {
            $last = SimSession::query()->where('user_id', $user->id)->where('scenario', $scenario)->where('difficulty', $level)->where('status', 'finished')
                ->latest('finished_at')->latest('id')->limit(2)->pluck('score');
            if ($last->count() < 2 || $last->contains(fn ($score) => (int) $score < self::UNLOCK_SCORE)) {
                break;
            }
            $open[] = self::LEVELS[$i + 1];
        }

        return $open;
    }

    /**
     * Who the AI is this time: a kind of person and a first name, avoiding the kind used last time here.
     *
     * @return array{who: string, name: string}
     */
    private function person(User $user, string $scenario): array
    {
        $role = self::scenarioOrFail($scenario)['role'];
        $kinds = SimScenarios::PEOPLE[$role];
        $last = SimSession::query()->where('user_id', $user->id)->where('scenario', $scenario)->latest('id')->first()?->persona['who'] ?? null;
        $choices = array_values(array_filter($kinds, fn (string $k) => $k !== $last)) ?: $kinds;

        return ['who' => $choices[array_rand($choices)], 'name' => SimScenarios::NAMES[array_rand(SimScenarios::NAMES)]];
    }

    /** Finished practice sessions: "conversations handled" (Sprint 42.3). */
    public function handled(User $user): int
    {
        return SimSession::query()->where('user_id', $user->id)->where('status', 'finished')->count();
    }

    private function say(SimSession $session, string $instruction): string
    {
        $s = self::scenarioOrFail($session->scenario);
        $e = $session->persona['example'] ?? [];
        $example = collect(['type' => 'Type', 'suburb' => 'Suburb', 'state' => 'State', 'bedrooms' => 'Bedrooms', 'bathrooms' => 'Bathrooms', 'car_spaces' => 'Car spaces', 'price_guide' => 'Price guide'])
            ->filter(fn (string $label, string $key) => isset($e[$key]) && $e[$key] !== '')->map(fn (string $label, string $key) => $label.': '.$e[$key])->implode('; ');
        $rules = strtr(Brand::text(self::PLAY_RULES), ['{role}' => $s['role'], '{brief}' => $s['brief'], '{mood}' => self::DIFFICULTIES[$session->difficulty] ?? '', '{example}' => $example,
            '{who}' => (string) ($session->persona['who'] ?? 'a typical person in this situation'), '{name}' => (string) ($session->persona['name'] ?? 'Sam')]);
        $ask = ($session->turns === [] ? '' : "The conversation so far:\n".$this->transcript($session)."\n\n").$instruction;
        $text = Str::squish($this->ai->complete((string) config('ai.models.checker'), $rules, [['type' => 'text', 'text' => $ask]], 400)->text);
        $text = trim((string) preg_replace('/^(?:vendor|buyer|principal|ai)\s*:\s*/i', '', trim($text, " \"\n")));
        foreach (WordingChecks::contactDetails($text) as $found) {
            $text = str_replace($found, '', $text);
        }
        if ($text === '') {
            throw new AiException('Empty reply');
        }

        return Str::limit($text, 1200, '');
    }

    private function transcript(SimSession $session): string
    {
        $role = ucfirst((string) $session->persona['role']);

        return collect($session->turns)->map(fn (array $t) => ($t['who'] === 'agent' ? 'Agent' : $role).': '.$t['text'])->implode("\n");
    }

    private function reference(SimSession $session): string
    {
        return 'academy-sim:'.$session->id;
    }
}
