<?php

namespace App\Domain\Academy;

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

    public const SCENARIOS = [
        'appraisal' => ['label' => 'Listing appraisal', 'role' => 'vendor', 'blurb' => 'A homeowner is thinking of selling. Find out what they need and win the listing.',
            'brief' => 'You are a homeowner thinking of selling this property. You are meeting the agent for an appraisal. You have not chosen an agent yet. You care about the price, the timing of your next move and whether you can trust the agent.'],
        'commission' => ['label' => 'Fee objection', 'role' => 'vendor', 'blurb' => 'The vendor says another agent will do it for less. Show your value.',
            'brief' => 'You are selling this property and like this agent, but another agent has quoted a lower commission. You want to know why you should pay more.'],
        'price_review' => ['label' => 'Price conversation', 'role' => 'vendor', 'blurb' => 'Three weeks in, few enquiries. Talk the vendor through the price guide.',
            'brief' => 'Your property has been on the market for three weeks with fewer enquiries than you hoped. You believe it is worth more than buyers are saying and you are reluctant to change the price guide.'],
        'buyer_offer' => ['label' => 'Buyer negotiation', 'role' => 'buyer', 'blurb' => 'A buyer opens low. Negotiate honestly for your vendor.',
            'brief' => 'You are a buyer who likes this property. You want to pay as little as possible and open with an offer about 8% under the price guide. You have finance pre-approval. You will move up if the agent gives good reasons, but not past the top of the guide.'],
        'upsell' => ['label' => 'Marketing and styling', 'role' => 'vendor', 'blurb' => 'The vendor isn\'t sure about paying for marketing or styling. Explain the value.',
            'brief' => 'You have listed this property with the agent. You are unsure about paying extra for a marketing package and styling, and you want to keep costs down.'],
        'interview' => ['label' => 'Job interview', 'role' => 'principal', 'blurb' => 'A principal interviews you for a sales role. Answer clearly and ask good questions.',
            'brief' => 'You are the principal of a real estate agency interviewing the user for a sales agent role. Ask about how they win listings, handle rejection, work with buyers and what they want from the job. One question at a time. Recent listings like this one are typical of your agency.'],
    ];

    public const DIFFICULTIES = [
        'easy' => 'Be friendly and open. Raise one mild concern.',
        'realistic' => 'Behave like a typical person in this situation: polite, a little cautious, with two or three real concerns.',
        'tough' => 'Be sceptical and push back firmly on weak answers, but stay civil. Raise several concerns and don\'t be won over easily.',
    ];

    private const PLAY_RULES = <<<'TXT'
You are role-playing with an Australian real estate agent who is practising on {brand}'s Academy. Stay in character as the {role} the whole time.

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
        if (! isset(self::SCENARIOS[$scenario], self::DIFFICULTIES[$difficulty])) {
            throw ValidationException::withMessages(['scenario' => 'Choose a scenario.']);
        }
        if (! $this->ai->available()) {
            throw ValidationException::withMessages(['practice' => 'Practice isn’t available right now. Please try again later.']);
        }
        $this->credits->ensure($agencyId, 'Practice', 'practice');

        $session = SimSession::query()->create([
            'agency_id' => $agencyId, 'user_id' => $user->id, 'scenario' => $scenario, 'difficulty' => $difficulty,
            'persona' => ['role' => self::SCENARIOS[$scenario]['role'], 'example' => $this->example($agencyId)], 'turns' => [],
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
        $s = self::SCENARIOS[$session->scenario];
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

    private function say(SimSession $session, string $instruction): string
    {
        $s = self::SCENARIOS[$session->scenario];
        $e = $session->persona['example'] ?? [];
        $example = collect(['type' => 'Type', 'suburb' => 'Suburb', 'state' => 'State', 'bedrooms' => 'Bedrooms', 'bathrooms' => 'Bathrooms', 'car_spaces' => 'Car spaces', 'price_guide' => 'Price guide'])
            ->filter(fn (string $label, string $key) => isset($e[$key]) && $e[$key] !== '')->map(fn (string $label, string $key) => $label.': '.$e[$key])->implode('; ');
        $rules = strtr(Brand::text(self::PLAY_RULES), ['{role}' => $s['role'], '{brief}' => $s['brief'], '{mood}' => self::DIFFICULTIES[$session->difficulty] ?? '', '{example}' => $example]);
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
