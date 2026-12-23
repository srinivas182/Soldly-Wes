<?php

namespace App\Domain\Copilot;

use App\Domain\Agent\MyDay;
use App\Domain\Agent\Tasks;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Ai\AiResult;
use App\Domain\Brand\Models\BrandKit;
use App\Domain\Contact\Models\Contact;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Dashboard\ActionDashboard;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Shared\Search\GlobalSearch;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The AI agent copilot (Sprint 14.5). It drafts, summarises and suggests; the agent checks and sends
 * (decision 3). Every answer lists the records it used, reads only what the agent's role allows,
 * takes figures from those records, and leaves legal and financial questions to advisers.
 */
class Copilot
{
    private const SYSTEM = 'You are the copilot for an Australian real estate agent using {brand}. Write in plain Australian English, warm and brief. '
        .'Use only the facts given. Never invent figures: use prices and amounts exactly as they appear in the facts, or leave them out. '
        .'Never give legal, tax or financial advice; say a conveyancer or adviser should answer. Never promise anything on the seller’s behalf. '
        .'Never write a price lower than the listing’s advertised price or range.';

    /** Words in a question that never name a person or home (Sprint 54.4). */
    private const QUESTION_WORDS = ['what', 'whats', 'what\'s', 'where', 'when', 'who', 'how', 'why', 'which', 'the', 'and', 'for', 'with', 'about', 'status', 'lead', 'leads',
        'prospect', 'seller', 'buyer', 'contact', 'show', 'tell', 'give', 'find', 'are', 'was', 'has', 'have', 'did', 'does', 'can', 'could', 'should', 'this', 'that', 'from',
        'any', 'all', 'our', 'his', 'her', 'their', 'there', 'last', 'next', 'stage', 'deal', 'home', 'house', 'property', 'listing', 'please', 'update', 'latest', 'into', 'been'];

    public function __construct(
        private readonly AiClient $ai,
        private readonly CopilotUsage $usage,
        private readonly ActionDashboard $dashboard,
        private readonly Searches $searches,
        private readonly Pipeline $pipeline,
        private readonly Tasks $tasks,
    ) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    // ---- Drafts --------------------------------------------------------------------------

    /** A reply to a buyer's conversation, in the agency's tone, for the agent to edit and send. */
    public function draftReply(User $user, int $agencyId, string $area, Conversation $conversation): CopilotRequest
    {
        $listing = $this->listing($user, $area, (int) $conversation->listing_id);
        $contact = Contact::query()->find($conversation->contact_id);
        $messages = $conversation->messages()->where('direction', '!=', 'note')->latest('id')->limit(10)->get()->reverse()
            ->map(fn ($m) => ($m->direction === 'in' ? 'Buyer' : 'Agent').': '.Str::limit((string) $m->body, 600))->implode("\n");
        [$facts, $amounts, $sources] = $this->listingFacts($listing, $area);
        $sources[] = ['type' => 'conversation', 'label' => 'Conversation with '.($contact?->displayName() ?? 'the buyer'), 'href' => "/{$area}/inbox/{$conversation->id}"];
        $last = (string) $conversation->messages()->where('direction', 'in')->latest('id')->value('body');
        if (Guard::needsAdviser($last)) {
            return $this->record($user, $agencyId, 'draft', 'Hi '.Str::before($contact?->displayName() ?? 'there', ' ').",\n\nThanks for your question. That one is best answered by your conveyancer, and the contract and disclosure documents are available on request. Happy to send them through.\n\n".$user->name, $sources, null, counted: true);
        }

        return $this->write($user, $agencyId, 'draft', "Draft the agent’s next reply to this buyer. Sign it from {$user->name}. Tone: ".$this->tone($agencyId).". Reply with the message only.\n\n"
            ."Listing facts:\n{$facts}\n\nConversation so far:\n{$messages}", $amounts, $sources, 700);
    }

    /**
     * Who to call first after an inspection, with a draft message each: buyers who rated their
     * interest, asked about price or came more than once.
     *
     * @return array{request: CopilotRequest, people: list<array{name: string, reason: string, phone: string|null, email: string|null, href: string|null, draft: string}>}
     */
    public function followUps(User $user, int $agencyId, string $area, Inspection $inspection): array
    {
        $listing = $this->listing($user, $area, $inspection->listing_id) ?? throw ValidationException::withMessages(['copilot' => 'You can’t see that listing.']);
        /** @var list<array{score: int, contact: Contact, reason: string, feedback: string}> $people */
        $people = [];
        foreach (InspectionAttendance::query()->where('inspection_id', $inspection->id)->with('contact')->get() as $a) {
            $contact = $a->contact;
            if (! $contact instanceof Contact) {
                continue;
            }
            $visits = InspectionAttendance::query()->where('listing_id', $listing->id)->where('contact_id', $a->contact_id)->count();
            $fb = $a->feedback ?? [];
            $feedback = implode(' ', array_filter([
                isset($fb['opinion']) ? 'Thought: '.$fb['opinion'].'.' : null,
                isset($fb['price']) ? 'On price: '.$fb['price'].'.' : null,
                $fb['comments'] ?? null,
                ($fb['wants_contract'] ?? false) ? 'Asked for the contract.' : null,
            ]));
            $askedPrice = isset($fb['price']) || preg_match('/price|how much|offer|range|expect/i', $feedback.' '.(string) $a->notes) === 1;
            $score = ['hot' => 3, 'warm' => 2, 'cold' => 0][$a->interest ?? ''] ?? 1;
            $score += $askedPrice ? 2 : 0;
            $score += $visits > 1 ? 2 : 0;
            $reason = implode(', ', array_filter([
                $a->interest !== null ? 'rated '.strtolower(InspectionAttendance::INTEREST[$a->interest] ?? $a->interest) : null,
                $askedPrice ? 'asked about price' : null,
                $visits > 1 ? "came {$visits} times" : null,
            ])) ?: 'came to the open home';
            $people[] = ['score' => $score, 'contact' => $contact, 'reason' => $reason, 'feedback' => $feedback];
        }
        usort($people, fn ($x, $y) => $y['score'] <=> $x['score']);
        $people = array_slice($people, 0, 12);
        [$facts, $amounts, $sources] = $this->listingFacts($listing, $area);
        $sources[] = ['type' => 'inspection', 'label' => 'Inspection on '.$inspection->starts_at->timezone('Australia/Sydney')->format('D j M, g:ia'), 'href' => "/{$area}/inspections/{$inspection->id}"];
        $drafts = [];
        if ($people !== []) {
            $list = collect($people)->map(fn ($p, $i) => ($i + 1).'. '.$p['contact']->displayName()." ({$p['reason']})".($p['feedback'] !== '' ? ' said: '.Str::limit($p['feedback'], 200) : ''))->implode("\n");
            $request = $this->write($user, $agencyId, 'follow_ups', "Write a short follow-up text message (under 320 characters) for each buyer, from {$user->name}, after the inspection. "
                ."Reply as JSON: {\"drafts\": [\"…\", …]} in the same order.\n\nListing facts:\n{$facts}\n\nBuyers:\n{$list}", $amounts, $sources, 1500, json: true);
            $drafts = array_values(array_map('strval', (array) ($request->meta['json']['drafts'] ?? [])));
        } else {
            $request = $this->record($user, $agencyId, 'follow_ups', 'Nobody has checked in at this inspection yet.', $sources, null, counted: false);
        }

        return ['request' => $request, 'people' => array_map(fn ($p, $i) => [
            'name' => $p['contact']->displayName(), 'reason' => $p['reason'], 'phone' => $p['contact']->mobile, 'email' => $p['contact']->email,
            'href' => $area === 'agency' ? "/agency/contacts/{$p['contact']->id}" : null, 'draft' => Guard::figures($drafts[$i] ?? '', $amounts)[0],
        ], $people, array_keys($people))];
    }

    /** Every current offer side by side, in plain words, for the vendor. */
    public function offerSummary(User $user, int $agencyId, string $area, Listing $listing): CopilotRequest
    {
        $this->listing($user, $area, $listing->id) ?? throw ValidationException::withMessages(['copilot' => 'You can’t see that listing.']);
        $offers = Offer::query()->withoutGlobalScopes()->with(['current'])->where('listing_id', $listing->id)->whereIn('status', ['submitted', 'countered', 'accepted'])->orderBy('id')->get();
        [$facts, $amounts, $sources] = $this->listingFacts($listing, $area);
        $lines = [];
        foreach ($offers as $i => $o) {
            $v = $o->current;
            if ($v === null) {
                continue;
            }
            $price = intdiv((int) $v->price_cents, 100);
            $amounts[] = $price;
            if ($v->deposit_cents !== null) {
                $amounts[] = intdiv((int) $v->deposit_cents, 100);
            }
            $lines[] = 'Offer '.($i + 1).': $'.number_format($price).', deposit '.($v->deposit_cents !== null ? '$'.number_format(intdiv((int) $v->deposit_cents, 100)) : 'not stated')
                .', settlement '.($v->settlement_days !== null ? $v->settlement_days.' days' : 'not stated').', conditions: '.(implode('; ', array_map(fn (array $c) => $c['type'].(isset($c['days']) ? " ({$c['days']} days)" : ''), $v->conditions ?? [])) ?: 'none')
                .', finance: '.($o->buyer_confirmed_at !== null ? 'buyer confirmed' : 'not confirmed').', status: '.$o->status;
        }
        $sources[] = ['type' => 'offers', 'label' => count($lines).' offers', 'href' => "/{$area}/offers/{$listing->public_id}"];
        if ($lines === []) {
            return $this->record($user, $agencyId, 'offers', 'There are no current offers on this listing.', $sources, null, counted: false);
        }

        return $this->write($user, $agencyId, 'offers', 'Write a plain-English summary of these offers for the vendor: one short paragraph per offer, then one line on what differs between them. '
            ."Don’t recommend one; end with: “Your conveyancer can advise on the contract terms.”\n\nListing facts:\n{$facts}\n\nOffers:\n".implode("\n", $lines), $amounts, $sources, 1200);
    }

    // ---- Notes after a call or appraisal -------------------------------------------------

    /**
     * Turns a few spoken or typed lines into a tidy note, tasks with dates and a suggested next step.
     * Nothing is saved until the agent confirms each item.
     */
    public function notes(User $user, int $agencyId, string $text, ?PipelineDeal $deal, ?CopilotRequest $existing = null): CopilotRequest
    {
        $today = now('Australia/Sydney')->format('l j F Y');
        $context = $deal !== null ? "Prospect: {$deal->name}, {$deal->address}, stage: ".(PipelineDeal::STAGES[$deal->stage] ?? $deal->stage) : 'No prospect chosen.';
        $prompt = "Today is {$today}. Turn the agent’s notes into JSON: {\"note\": \"a tidy note in full sentences\", \"tasks\": [{\"title\": \"…\", \"due\": \"YYYY-MM-DD\" or null}], "
            .'"stage": one of '.implode(', ', array_keys(PipelineDeal::STAGES))." or null, \"next_action\": \"…\" or null}. Only include tasks and a stage the notes clearly support.\n\n{$context}\n\nNotes:\n".Str::limit($text, 4000);
        $sources = $deal !== null ? [['type' => 'deal', 'label' => 'Prospect: '.$deal->name, 'href' => "/agent/pipeline/{$deal->id}"]] : [];

        return $this->write($user, $agencyId, 'notes', $prompt, [], $sources, 900, json: true, existing: $existing, meta: ['deal_id' => $deal?->id, 'text' => Str::limit($text, 4000)]);
    }

    /** What the person wants changed in the CRM, as JSON for CrmActions (Sprint 50.10). */
    public function actionIntent(User $user, int $agencyId, string $text): CopilotRequest
    {
        $today = now('Australia/Sydney')->format('l j F Y');
        $stages = implode(', ', array_keys(PipelineDeal::STAGES));
        $prompt = "Today is {$today}. Turn the agent’s request into JSON: {\"action\": one of make_prospect, move, mark_lost, add_task, add_note, overdue, none; "
            ."\"who\": the person's name as said, or null; \"address\": a home address if said, or null; \"stage\": one of {$stages} or null; "
            .'"reason": why it was lost, or null; "task": the task in a few words, or null; "due": "YYYY-MM-DD" or null; "note": the note, or null}. '
            ."Use only what was said.\n\nThe request:\n".Str::limit($text, 600);

        return $this->write($user, $agencyId, 'action', $prompt, [], [], 300, json: true, meta: ['text' => Str::limit($text, 600)]);
    }

    /**
     * Quick add by voice or a few words (Sprint 50.7): who the person is and what to do next, as fields for the
     * quick-add form. Nothing is saved until the agent checks the form and presses Add.
     */
    public function quickAdd(User $user, int $agencyId, string $text, ?CopilotRequest $existing = null): CopilotRequest
    {
        $today = now('Australia/Sydney')->format('l j F Y');
        $prompt = "Today is {$today}. Turn what the agent said about a new person into JSON: {\"type\": \"seller\" or \"buyer\", \"name\": \"…\", \"phone\": \"…\" or null, "
            .'"email": "…" or null, "address": "the home they own or want, if said" or null, "note": "a tidy note in full sentences", "follow_up": "what to do next" or null, '
            .'"due": "YYYY-MM-DD" or null}. Use only what was said; never guess a phone number or email.'."\n\nWhat the agent said:\n".Str::limit($text, 2000);

        return $this->write($user, $agencyId, 'quick_add', $prompt, [], [], 600, json: true, existing: $existing, meta: ['text' => Str::limit($text, 2000)]);
    }

    /**
     * Saves the items the agent ticked.
     *
     * @param  array{note?: bool, tasks?: list<int>, stage?: bool, next_action?: bool}  $confirm
     * @return array{saved: list<string>}
     */
    public function applyNotes(User $user, int $agencyId, CopilotRequest $request, array $confirm): array
    {
        $json = (array) ($request->meta['json'] ?? []);
        $deal = isset($request->meta['deal_id']) ? PipelineDeal::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->whereKey((int) $request->meta['deal_id'])->first() : null;
        $saved = [];
        if (($confirm['note'] ?? false) && is_string($json['note'] ?? null) && $deal !== null) {
            $this->pipeline->activity($deal, $user, 'note', (string) $json['note']);
            $saved[] = 'note';
        }
        foreach ((array) ($json['tasks'] ?? []) as $i => $task) {
            if (in_array((int) $i, $confirm['tasks'] ?? [], true) && is_array($task) && is_string($task['title'] ?? null)) {
                $this->tasks->create($agencyId, $user, ['title' => mb_substr($task['title'], 0, 200), 'due_at' => is_string($task['due'] ?? null) ? $task['due'].' 09:00' : null,
                    'about_type' => $deal !== null ? 'deal' : null, 'about_id' => $deal?->id], 'copilot');
                $saved[] = 'task';
            }
        }
        if (($confirm['stage'] ?? false) && $deal !== null && is_string($json['stage'] ?? null) && array_key_exists($json['stage'], PipelineDeal::STAGES)) {
            $this->pipeline->move($deal, $json['stage'], $user);
            $saved[] = 'stage';
        }
        if (($confirm['next_action'] ?? false) && $deal !== null && is_string($json['next_action'] ?? null)) {
            $deal->forceFill(['next_action' => mb_substr($json['next_action'], 0, 190)])->save();
            $saved[] = 'next_action';
        }
        $request->forceFill(['outcome' => $saved === [] ? 'discarded' : 'used'])->save();

        return ['saved' => $saved];
    }

    // ---- Questions and searches -------------------------------------------------------------

    /**
     * A question from the copilot panel. Database questions become a SoldSolo search (shown as
     * results the agent can save); other questions are answered from what's on the screen.
     *
     * @return array{request: CopilotRequest, results: list<array{label: string, detail: string|null, href: string|null}>|null, query: array{type: string, listing_id: int|null, listing: string|null, days: int|null}|null, action?: array<string, mixed>}
     */
    public function ask(User $user, int $agencyId, string $area, string $question, ?string $page): array
    {
        if (Guard::needsAdviser($question)) {
            return ['request' => $this->record($user, $agencyId, 'ask', Guard::adviserAnswer(), [], $question, counted: false), 'results' => null, 'query' => null];
        }
        // Sprint 50.10: requests to change the CRM become a confirm card; nothing changes until the person confirms.
        if (in_array($area, ['agent', 'agency'], true) && CrmActions::looksLikeAction($question)) {
            $request = $this->actionIntent($user, $agencyId, $question);
            $intent = (array) ($request->meta['json'] ?? []);
            if (in_array($intent['action'] ?? 'none', CrmActions::KINDS, true)) { // otherwise it's a question after all: answer it as one
                $card = app(CrmActions::class)->propose($user, $area, $request, [...$intent, 'text' => $question]);

                return ['request' => $request->refresh(), 'results' => null, 'query' => null, 'action' => $card];
            }
        }
        $query = $this->searches->understand($question, $user, $area);
        if ($query !== null) {
            $results = $this->searches->run($user, $agencyId, $area, $query);
            $request = $this->record($user, $agencyId, 'search', count($results).' found: '.Searches::describe($query), [], $question, counted: false, meta: ['query' => $query]);

            return ['request' => $request, 'results' => $results, 'query' => $query];
        }
        [$facts, $amounts, $sources] = $this->pageFacts($user, $agencyId, $area, $page);
        // Sprint 54.4 (owner, 23 Dec 2026): any question, not only about this page. People, prospects and homes named
        // in the question are looked up across the agency (what this person may see), and how-to questions are answered.
        [$found, $foundAmounts, $foundSources] = $this->recordFacts($user, $agencyId, $area, $question);
        $answer = $this->write($user, $agencyId, 'ask', 'Answer the agent’s question in at most 150 words. For anything about their buyers, sellers, prospects, homes or figures, '
            .'use only the records and page facts below, and say plainly when they don’t hold the answer. For how-to questions about '.Brand::name().' or general Australian '
            .'real estate practice, answer helpfully in general terms, without inventing records, prices or settings.'
            ."\n\nRecords found for this question:\n".($found ?: 'None.')."\n\nOn the page they are looking at:\n".($facts ?: 'Nothing specific.')
            ."\n\nQuestion: ".Str::limit($question, 600), [...$amounts, ...$foundAmounts], [...$foundSources, ...$sources], 600);

        return ['request' => $answer, 'results' => null, 'query' => null];
    }

    // ---- Morning brief ------------------------------------------------------------------------

    /**
     * The 7am brief: the five things that matter most today, each with its reason and link, and a
     * paragraph for each appointment. Written from rules; the AI only polishes the appointment
     * paragraphs when available. Doesn't count towards the allowance.
     */
    public function brief(User $user, int $agencyId): CopilotRequest
    {
        $day = app(MyDay::class)->for($user, $agencyId);
        $top = [];
        foreach ($this->dashboard->actions($user, 'agent') as $a) {
            $top[] = ['title' => $a['title'], 'why' => $a['detail'], 'href' => $a['href'], 'label' => $a['label']];
        }
        foreach (array_merge($day['tasks']['overdue'], $day['tasks']['today']) as $t) {
            $top[] = ['title' => $t['title'], 'why' => $t['due_at'] !== null && Carbon::parse($t['due_at'])->isPast() ? 'Overdue task' : 'Task due today', 'href' => $t['about']['href'] ?? '/agent', 'label' => 'Open'];
        }
        $top = array_slice($top, 0, 5);
        $appointments = [];
        foreach ($day['timeline'] as $item) {
            if ($item['kind'] === 'Your calendar') {
                continue;
            }
            $appointments[] = ['at' => $item['starts_at'], 'kind' => $item['kind'], 'title' => $item['title'], 'brief' => $this->appointmentFacts($user, $item)];
        }
        $text = 'Your day: '.count($day['timeline']).' appointments, '.count($day['tasks']['overdue']).' overdue tasks.';
        $model = null;
        if ($this->ai->available() && $appointments !== []) {
            try {
                $result = $this->ai->complete((string) config('copilot.fast_model'), Brand::text(self::SYSTEM), [['type' => 'text', 'text' => 'For each appointment, write one short paragraph to prepare the agent: who is coming or who they are meeting, what they have seen or said, and open questions. '
                    .'Reply as JSON {"paragraphs": ["…"]} in order.'."\n\n".collect($appointments)->map(fn ($a, $i) => ($i + 1).". {$a['kind']}: {$a['title']}\n{$a['brief']}")->implode("\n\n")]], 1500);
                $paragraphs = (array) ($result->json()['paragraphs'] ?? []);
                foreach ($appointments as $i => $a) {
                    if (is_string($paragraphs[$i] ?? null)) {
                        $appointments[$i]['brief'] = Guard::figures($paragraphs[$i], [])[0];
                    }
                }
                $model = $result;
            } catch (AiException) {
                // the rule-based paragraphs stand
            }
        }

        return $this->record($user, $agencyId, 'brief', $text, [], null, counted: false, meta: ['top' => $top, 'appointments' => $appointments, 'date' => now('Australia/Sydney')->toDateString()], result: $model);
    }

    // ---- Facts -------------------------------------------------------------------------------

    /** The listing if the agent's role lets them see it. */
    public function listing(User $user, string $area, int $listingId): ?Listing
    {
        return $this->dashboard->listingIds($user, $area)->contains($listingId) ? Listing::acrossAgencies()->whereKey($listingId)->first() : null;
    }

    /**
     * @return array{0: string, 1: list<int|float>, 2: list<array{type: string, label: string, href: string|null}>}
     */
    private function listingFacts(?Listing $listing, string $area): array
    {
        if ($listing === null) {
            return ['', [], []];
        }
        $amounts = array_values(array_filter([$listing->price_min, $listing->price_max, $listing->sold_price_disclosed ? $listing->sold_price : null], fn ($v) => $v !== null));
        $enquiries = Enquiry::query()->withoutGlobalScopes()->where('listing_id', $listing->id)->count();
        $next = Inspection::query()->where('listing_id', $listing->id)->whereNull('cancelled_at')->where('starts_at', '>', now())->orderBy('starts_at')->first();
        $facts = implode("\n", array_filter([
            'Address: '.$listing->displayAddress(),
            'Status: '.$listing->status->label(),
            'Advertised price: '.($listing->price_display ?: ($listing->price_min !== null ? '$'.number_format((int) $listing->price_min).($listing->price_max !== null ? ' to $'.number_format((int) $listing->price_max) : '') : 'not shown')),
            $listing->headline !== null ? 'Headline: '.$listing->headline : null,
            'Bedrooms '.($listing->bedrooms ?? '?').', bathrooms '.($listing->bathrooms ?? '?').', car spaces '.($listing->car_spaces ?? '?'),
            $listing->description !== null ? 'Description: '.Str::limit((string) $listing->description, 900) : null,
            "Enquiries so far: {$enquiries}",
            $next !== null ? 'Next inspection: '.$next->starts_at->timezone('Australia/Sydney')->format('l j F, g:ia') : 'No inspection booked',
        ]));
        foreach ([(string) $listing->price_display] as $display) {
            if (preg_match_all('/\$\s?(\d[\d,]*)(\s?(k|m))?/i', $display, $m, PREG_SET_ORDER) > 0) {
                foreach ($m as $hit) {
                    $amounts[] = (int) str_replace(',', '', $hit[1]) * match (strtolower($hit[3] ?? '')) {
                        'k' => 1000, 'm' => 1_000_000, default => 1,
                    };
                }
            }
        }

        return [$facts, $amounts, [['type' => 'listing', 'label' => $listing->displayAddress(), 'href' => GlobalSearch::listingUrl($area, $listing)]]];
    }

    /**
     * Facts for whatever page the panel was opened on: a listing, a contact, a prospect or a
     * conversation the agent can see.
     *
     * @return array{0: string, 1: list<int|float>, 2: list<array{type: string, label: string, href: string|null}>}
     */
    private function pageFacts(User $user, int $agencyId, string $area, ?string $page): array
    {
        $path = (string) parse_url((string) $page, PHP_URL_PATH);
        if (preg_match('#/(?:listings|offers)/([0-9a-z]{26})#', $path, $m) === 1) {
            $id = Listing::acrossAgencies()->where('public_id', $m[1])->value('id');

            return $id !== null ? $this->listingFacts($this->listing($user, $area, (int) $id), $area) : ['', [], []];
        }
        if (preg_match('#/inbox/(\d+)#', $path, $m) === 1 && ($c = rescue(fn () => app(InboxAccess::class)->find($user, $area, (int) $m[1]), null, false)) instanceof Conversation) {
            [$facts, $amounts, $sources] = $this->listingFacts($c->listing_id !== null ? Listing::acrossAgencies()->whereKey($c->listing_id)->first() : null, $area);
            $msgs = $c->messages()->where('direction', '!=', 'note')->latest('id')->limit(8)->get()->reverse()->map(fn ($x) => ($x->direction === 'in' ? 'Buyer' : 'Agent').': '.Str::limit((string) $x->body, 400))->implode("\n");

            return [$facts."\nConversation:\n".$msgs, $amounts, $sources];
        }
        if (preg_match('#/pipeline/(\d+)#', $path, $m) === 1 && ($d = PipelineDeal::query()->where('agency_id', $agencyId)->find((int) $m[1])) instanceof PipelineDeal && ($area !== 'agent' || $d->agent_id === $user->id)) {
            $acts = $d->activities()->latest('id')->limit(8)->get()->map(fn ($a) => $a->happened_at->timezone('Australia/Sydney')->format('j M').': '.Str::limit((string) $a->body, 300))->implode("\n");

            return ["Prospect: {$d->name}, {$d->address}\nStage: ".(PipelineDeal::STAGES[$d->stage] ?? $d->stage)."\nExpected price: ".($d->expected_price !== null ? '$'.number_format((int) $d->expected_price) : 'not set')."\nHistory:\n{$acts}",
                $d->expected_price !== null ? [(int) $d->expected_price] : [], [['type' => 'deal', 'label' => 'Prospect: '.$d->name, 'href' => "/{$area}/pipeline/{$d->id}"]]];
        }

        return ['', [], []];
    }

    /**
     * Prospects, contacts and homes the question names, across the agency, limited to what this person may
     * see (Sprint 54.4): agents see their own prospects and the contacts they may open.
     *
     * @return array{0: string, 1: list<int|float>, 2: list<array{type: string, label: string, href: string|null}>}
     */
    private function recordFacts(User $user, int $agencyId, string $area, string $question): array
    {
        if (! in_array($area, ['agent', 'agency'], true)) {
            return ['', [], []];
        }
        $words = collect(preg_split('/[^\p{L}\p{N}@.\-]+/u', mb_strtolower($question)) ?: [])
            ->filter(fn (string $w) => mb_strlen($w) >= 3 && ! in_array($w, self::QUESTION_WORDS, true))->unique()->take(6)->values();
        if ($words->isEmpty()) {
            return ['', [], []];
        }
        $rank = fn (string $text) => $words->filter(fn (string $w) => str_contains(mb_strtolower($text), $w))->count();
        $any = function ($q, array $columns) use ($words): void {
            $q->where(function ($w) use ($words, $columns): void {
                foreach ($words as $word) {
                    foreach ($columns as $col) {
                        $w->orWhereRaw("lower(coalesce({$col}, '')) like ?", ['%'.addcslashes($word, '%_\\').'%']);
                    }
                }
            });
        };
        $lines = [];
        $amounts = [];
        $sources = [];

        $deals = PipelineDeal::query()->where('agency_id', $agencyId)->when($area === 'agent', fn ($q) => $q->where('agent_id', $user->id));
        $any($deals, ['name', 'address', 'email']);
        foreach ($deals->with('agent')->latest('updated_at')->limit(20)->get()->sortByDesc(fn (PipelineDeal $d) => $rank("{$d->name} {$d->address} {$d->email}"))->take(3) as $d) {
            $acts = $d->activities()->limit(4)->get()->map(fn ($a) => $a->happened_at->timezone('Australia/Sydney')->format('j M').': '.Str::limit((string) $a->body, 160))->implode('; ');
            $lines[] = "Seller prospect: {$d->name}, {$d->address}. Stage: ".(PipelineDeal::STAGES[$d->stage] ?? $d->stage).'. Agent: '.($d->agent->name ?? 'not assigned').'. '
                .'Expected price: '.($d->expected_price !== null ? '$'.number_format((int) $d->expected_price) : 'not set').'. '
                .'Next step: '.($d->next_action !== null ? $d->next_action.($d->next_action_at !== null ? ' by '.$d->next_action_at->timezone('Australia/Sydney')->format('D j M') : '') : 'none').'. '
                .'Recent: '.($acts ?: 'nothing logged').'.';
            if ($d->expected_price !== null) {
                $amounts[] = (int) $d->expected_price;
            }
            $sources[] = ['type' => 'deal', 'label' => 'Prospect: '.$d->name, 'href' => "/{$area}/pipeline/{$d->id}"];
        }

        $contacts = Contact::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->whereNull('merged_into_id')
            ->when($area === 'agent', fn ($q) => $q->where(fn ($v) => $v->where('private', false)->orWhere('owner_user_id', $user->id)->orWhere('agent_id', $user->id)));
        $any($contacts, ['name', 'email']);
        foreach ($contacts->latest('updated_at')->limit(20)->get()->sortByDesc(fn (Contact $c) => $rank("{$c->name} {$c->email}"))->take(3) as $c) {
            $last = Conversation::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->where('contact_id', $c->id)->latest('last_message_at')->first();
            $msg = $last?->messages()->where('direction', '!=', 'note')->latest('id')->first();
            $lines[] = "Contact: {$c->displayName()} (".(Contact::KINDS[$c->kind] ?? $c->kind).'), '.implode(', ', array_filter([$c->email, $c->mobile])).'. '
                .($msg !== null ? 'Last message ('.($msg->direction === 'in' ? 'from them' : 'from the agency').', '.$msg->created_at?->timezone('Australia/Sydney')->format('j M').'): '.Str::limit((string) $msg->body, 200).'. Inbox status: '.str_replace('_', ' ', (string) $last->status).'.' : 'No messages yet.');
            $sources[] = ['type' => 'contact', 'label' => 'Contact: '.$c->displayName(), 'href' => "/{$area}/contacts/{$c->id}"];
        }

        foreach ($words as $word) {
            foreach (app(GlobalSearch::class)->search($user, $area, $word) as $group) {
                if ($group['group'] !== 'Listings') {
                    continue;
                }
                foreach (array_slice($group['items'], 0, 2) as $item) {
                    $lines[] = "Listing: {$item['label']} ({$item['detail']}).";
                    $sources[] = ['type' => 'listing', 'label' => $item['label'], 'href' => $item['href']];
                }
            }
        }

        return [implode("\n", array_unique($lines)), $amounts, array_values(array_unique($sources, SORT_REGULAR))];
    }

    /** @param  array{kind: string, title: string, href: string|null}  $item */
    private function appointmentFacts(User $user, array $item): string
    {
        if (preg_match('#/inspections/(\d+)#', (string) $item['href'], $m) === 1 && ($i = Inspection::query()->find((int) $m[1])) !== null) {
            $booked = InspectionBooking::query()->with('contact')->where('inspection_id', $i->id)->where('status', 'booked')->get();
            $names = $booked->map(fn ($b) => $b->contact?->displayName())->filter()->take(8)->implode(', ');
            $returning = $booked->filter(fn ($b) => InspectionAttendance::query()->where('listing_id', $i->listing_id)->where('contact_id', $b->contact_id)->exists())->count();

            return $booked->count().' booked'.($names !== '' ? " ({$names})" : '').($returning > 0 ? ", {$returning} coming back for another look" : '').'.';
        }
        if (preg_match('#/pipeline/(\d+)#', (string) $item['href'], $m) === 1 && ($d = PipelineDeal::query()->find((int) $m[1])) !== null) {
            $last = $d->activities()->latest('id')->value('body');

            return "Owners: {$d->name}. Stage: ".(PipelineDeal::STAGES[$d->stage] ?? $d->stage).'.'.($last !== null ? ' Last note: '.Str::limit((string) $last, 200) : '');
        }

        return '';
    }

    private function tone(int $agencyId): string
    {
        $tone = (string) (BrandKit::query()->where('agency_id', $agencyId)->value('tone') ?? '');

        return $tone !== '' ? $tone : 'friendly and professional';
    }

    // ---- Calling the model and recording -------------------------------------------------------

    /**
     * @param  list<int|float>  $amounts
     * @param  list<array{type: string, label: string, href: string|null}>  $sources
     * @param  array<string, mixed>  $meta
     */
    private function write(User $user, int $agencyId, string $feature, string $prompt, array $amounts, array $sources, int $max, bool $json = false, ?CopilotRequest $existing = null, array $meta = []): CopilotRequest
    {
        $this->usage->ensure($agencyId, $user, $feature);
        if (! $this->ai->available()) {
            throw ValidationException::withMessages(['copilot' => 'The copilot isn’t switched on yet.']);
        }
        try {
            $result = $this->ai->complete((string) config('copilot.model'), Brand::text(self::SYSTEM), [['type' => 'text', 'text' => $prompt]], $max);
        } catch (AiException $e) {
            throw ValidationException::withMessages(['copilot' => $e->getMessage()]);
        }
        $text = trim($result->text);
        if ($json) {
            try {
                $meta['json'] = $result->json();
            } catch (AiException) {
                throw ValidationException::withMessages(['copilot' => 'The copilot’s answer couldn’t be read. Try again.']);
            }
            $text = (string) json_encode($meta['json']);
        } else {
            [$text, $replaced] = Guard::figures($text, $amounts);
            $meta['figures_replaced'] = $replaced;
        }

        $request = $this->record($user, $agencyId, $feature, $text, $sources, $prompt, counted: true, meta: $meta, result: $result, existing: $existing);
        $this->usage->spend($agencyId, $user->id, $request->id); // one AI credit (Sprint 39.1)

        return $request;
    }

    /**
     * @param  list<array{type: string, label: string, href: string|null}>  $sources
     * @param  array<string, mixed>  $meta
     */
    private function record(User $user, int $agencyId, string $feature, string $answer, array $sources, ?string $prompt, bool $counted, array $meta = [], ?AiResult $result = null, ?CopilotRequest $existing = null): CopilotRequest
    {
        $request = $existing ?? new CopilotRequest(['agency_id' => $agencyId, 'user_id' => $user->id, 'feature' => $feature]);
        $request->fill([
            'status' => 'done', 'counted' => $counted, 'model' => $result?->model, 'input_tokens' => $result->inputTokens ?? 0, 'output_tokens' => $result->outputTokens ?? 0,
            'sources' => $sources, 'prompt' => $prompt !== null ? Str::limit($prompt, 20000) : null, 'answer' => $answer, 'meta' => array_merge($request->meta ?? [], $meta),
        ])->save();

        return $request;
    }

    /** @return Collection<int, int> */
    public function listingIds(User $user, string $area): Collection
    {
        return $this->dashboard->listingIds($user, $area);
    }
}
