<?php

namespace App\Domain\Performance;

use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Ai\AiClient;
use App\Domain\Booking\Booking;
use App\Domain\Brand\BrandKits;
use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Leads\Models\PipelineDeal;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The AI lead brief (Sprint 33.7), on every new lead and booking: who they are, what they looked
 * at, what they asked, whether they may also need to sell, the suggested next step and a draft
 * reply. Built from what Soldly already holds; Claude only writes it up and never invents facts.
 * The draft is always the agent's to edit and send.
 */
class LeadBriefs
{
    public const TYPES = ['conversation', 'deal', 'booking'];

    private const SELLING = '/\b(sell|selling|sold|appraisal|appraise|worth|value|my (home|house|place|unit))\b/i';

    public function __construct(private readonly BrandKits $brands) {}

    /**
     * Builds and stores the brief (again, if asked). Returns null when there's nobody to brief on.
     *
     * @return array{who: string, looked_at: string, asked: string, also_selling: string, next_step: string, draft: string}|null
     */
    public function generate(string $type, int $id): ?array
    {
        $facts = $this->facts($type, $id);
        if ($facts === null || ! app(AgentTools::class)->enabled($facts['agency_id'], $facts['agent_id'], 'briefs')) {
            return null;
        }
        [$brief, $model] = $this->write($facts);
        DB::table('lead_briefs')->updateOrInsert(['subject_type' => $type, 'subject_id' => $id], [
            'agency_id' => $facts['agency_id'], 'user_id' => $facts['agent_id'], 'contact_id' => $facts['contact_id'], 'brief' => json_encode($brief), 'model' => $model,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $brief;
    }

    /** @return array{who: string, looked_at: string, asked: string, also_selling: string, next_step: string, draft: string, at: string}|null */
    public function present(string $type, int $id): ?array
    {
        $row = DB::table('lead_briefs')->where('subject_type', $type)->where('subject_id', $id)->first(['brief', 'updated_at']);

        return $row !== null ? $this->shape($row) : null;
    }

    /** @return array{who: string, looked_at: string, asked: string, also_selling: string, next_step: string, draft: string, at: string}|null */
    public function latestFor(int $contactId): ?array
    {
        $row = DB::table('lead_briefs')->where('contact_id', $contactId)->latest('updated_at')->first(['brief', 'updated_at']);

        return $row !== null ? $this->shape($row) : null;
    }

    /**
     * What Soldly knows about the person and this lead.
     *
     * @return array{agency_id: int, agent_id: int|null, contact_id: int|null, agent: string, kind: string, name: string, facts: array<string, mixed>}|null
     */
    public function facts(string $type, int $id): ?array
    {
        [$agencyId, $agentId, $contact, $lead] = match ($type) {
            'conversation' => $this->fromConversation($id),
            'deal' => $this->fromDeal($id),
            'booking' => $this->fromBooking($id),
            default => [null, null, null, []],
        };
        if ($agencyId === null) {
            return null;
        }
        $agent = $agentId !== null ? User::query()->find($agentId) : null;
        $name = $contact?->displayName() ?? (string) ($lead['name'] ?? 'They');
        $facts = ['this lead' => $lead];
        if ($contact !== null) {
            $facts['person'] = array_filter([
                'kind' => $contact->kind, 'first contact' => ($contact->first_contact_at ?? $contact->created_at)?->setTimezone('Australia/Sydney')->format('j M Y'),
                'came from' => str_replace('_', ' ', (string) $contact->source), 'tags' => $contact->tags, 'agreed to marketing' => $contact->consents()->where('purpose', 'marketing')->whereNull('withdrawn_at')->exists() ? 'yes' : 'no',
                'interest lately' => $contact->engagement_score > 0 ? 'engagement score '.$contact->engagement_score : null,
            ]);
            $facts['homes they looked at'] = $this->homes($contact);
            $facts['earlier, from the agency\'s old system'] = $this->history($contact);
            $facts['what they said'] = DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')->where('conversations.contact_id', $contact->id)
                ->where('messages.direction', 'in')->orderByDesc('messages.created_at')->limit(3)->pluck('messages.body')->map(fn ($b) => Str::limit(trim((string) $b), 300))->all();
            $facts['open deals'] = DB::table('pipeline_deals')->where('contact_id', $contact->id)->whereNotIn('stage', ['lost', 'settled'])->pluck('stage')->all();
            $facts['bought through the agency'] = DB::table('sales')->where('buyer_contact_id', $contact->id)->exists();
        }

        return ['agency_id' => $agencyId, 'agent_id' => $agentId, 'contact_id' => $contact?->id, 'agent' => $agent !== null ? $agent->name : 'the agent', 'kind' => $type, 'name' => $name, 'facts' => $facts];
    }

    /**
     * @param  array{agency_id: int, agent_id: int|null, contact_id: int|null, agent: string, kind: string, name: string, facts: array<string, mixed>}  $f
     * @return array{0: array{who: string, looked_at: string, asked: string, also_selling: string, next_step: string, draft: string}, 1: string|null}
     */
    private function write(array $f): array
    {
        $plain = $this->plain($f);
        $ai = app(AiClient::class);
        if (! $ai->available()) {
            return [$plain, null];
        }
        try {
            $agency = Agency::query()->find($f['agency_id']);
            $result = $ai->complete((string) config('ai.models.writer'), trim('You brief an Australian real estate agent on a new lead in plain, short Australian English. Use only the facts given; '
                .'if something is unknown, say so; never invent names, homes, prices or needs. Reply with JSON only: {"who": one sentence, "looked_at": one sentence, "asked": one sentence, '
                .'"also_selling": one sentence on whether they may also need to sell and why (or "No sign of it"), "next_step": one concrete action for today, '
                .'"draft": a short first reply from the agent, signed with their first name, no more than 90 words}. '.$this->brands->resolve($agency)->voice()),
                [['type' => 'text', 'text' => 'Agent: '.$f['agent'].'. Lead type: '.$f['kind'].'. Name: '.$f['name'].".\nFacts: ".json_encode($f['facts'], JSON_UNESCAPED_UNICODE)]], 700);
            $json = $result->json();
            $pick = function (string $k) use ($json, $plain): string {
                $v = trim(is_string($json[$k] ?? null) ? $json[$k] : '');

                return $v !== '' ? mb_substr($v, 0, $k === 'draft' ? 1200 : 400) : $plain[$k];
            };

            return [['who' => $pick('who'), 'looked_at' => $pick('looked_at'), 'asked' => $pick('asked'), 'also_selling' => $pick('also_selling'), 'next_step' => $pick('next_step'), 'draft' => $pick('draft')], $result->model];
        } catch (Throwable $e) {
            report($e);

            return [$plain, null];
        }
    }

    /**
     * The brief without AI, from the same facts.
     *
     * @param  array{agent: string, kind: string, name: string, facts: array<string, mixed>}  $f
     * @return array{who: string, looked_at: string, asked: string, also_selling: string, next_step: string, draft: string}
     */
    private function plain(array $f): array
    {
        $person = (array) ($f['facts']['person'] ?? []);
        $lead = (array) ($f['facts']['this lead'] ?? []);
        $homes = (array) ($f['facts']['homes they looked at'] ?? []);
        $earlier = (array) ($f['facts']['earlier, from the agency\'s old system'] ?? []);
        $said = array_values(array_filter([(string) ($lead['message'] ?? $lead['notes'] ?? ''), ...(array) ($f['facts']['what they said'] ?? [])])); // this lead's own words first
        $first = Str::before($f['name'], ' ');
        $agentFirst = Str::before($f['agent'], ' ');
        $selling = ($person['kind'] ?? '') === 'vendor' || ($lead['kind'] ?? '') === 'appraisal' || in_array($lead['source'] ?? '', ['appraisal_request'], true)
            || preg_match(self::SELLING, implode(' ', $said)) === 1;
        $about = $lead['home'] ?? ($homes[0] ?? null);

        return [
            'who' => trim($f['name'].(isset($person['kind']) ? ', a '.$person['kind'] : '').(isset($person['first contact']) ? ', known since '.$person['first contact'] : ', new to you').'.'),
            'looked_at' => implode(' ', array_filter([
                $homes !== [] ? 'Looked at '.implode('; ', array_slice($homes, 0, 4)).'.' : ($earlier === [] ? 'No homes viewed that we know of.' : null),
                $earlier !== [] ? 'Earlier: '.implode('; ', array_slice($earlier, 0, 3)).'.' : null,
            ])),
            'asked' => $said !== [] ? '“'.Str::limit($said[0], 200).'”' : 'Nothing in writing yet.',
            'also_selling' => $selling ? 'Maybe: they mentioned selling or asked about an appraisal.' : 'No sign of it.',
            'next_step' => match ($f['kind']) {
                'booking' => 'Confirm the '.($lead['kind'] ?? 'booking').' and prepare for it.',
                'deal' => 'Call today to book the appraisal.',
                default => 'Reply within 15 minutes, then call.',
            },
            'draft' => "Hi {$first},\n\nThanks for getting in touch".($about !== null ? " about {$about}" : '').'. '.($selling ? 'I’d be glad to help with selling too. ' : '')
                ."When’s a good time for a quick call?\n\n{$agentFirst}",
        ];
    }

    /**
     * Open homes and enquiries brought from the old system (Sprint 34.3), e.g. "Came to 2 open homes at 12 Bay St, Ocean Grove (Mar 2026)".
     *
     * @return list<string>
     */
    private function history(Contact $contact): array
    {
        $rows = DB::table('contact_activities')->leftJoin('listings', 'listings.id', '=', 'contact_activities.listing_id')->where('contact_activities.contact_id', $contact->id)
            ->whereIn('contact_activities.kind', ['open_home', 'enquiry'])->orderByDesc('contact_activities.happened_at')->limit(40)
            ->get(['contact_activities.kind', 'contact_activities.happened_at', 'contact_activities.body', 'listings.street_number', 'listings.street_name', 'listings.suburb_name']);
        $groups = [];
        foreach ($rows as $r) {
            $home = $r->street_name !== null ? trim(trim(($r->street_number ?? '').' '.$r->street_name).', '.($r->suburb_name ?? ''), ', ')
                : trim((string) preg_replace('/^(Came to the open home at |Enquired about )/', '', Str::before((string) $r->body, "\n")), '.');
            $key = $r->kind.'|'.$home;
            $groups[$key] ??= ['kind' => $r->kind, 'home' => $home, 'count' => 0, 'last' => Carbon::parse($r->happened_at)];
            $groups[$key]['count']++;
        }

        return array_values(array_map(fn (array $g): string => ($g['kind'] === 'open_home'
            ? ($g['count'] > 1 ? "Came to {$g['count']} open homes at " : 'Came to an open home at ')
            : ($g['count'] > 1 ? "Enquired {$g['count']} times about " : 'Enquired about ')).$g['home'].' ('.$g['last']->setTimezone('Australia/Sydney')->format('M Y').')', array_slice($groups, 0, 6)));
    }

    /** @return list<string> */
    private function homes(Contact $contact): array
    {
        $ids = DB::table('conversations')->where('contact_id', $contact->id)->whereNotNull('listing_id')->pluck('listing_id')
            ->merge(DB::table('inspection_attendances')->where('contact_id', $contact->id)->pluck('listing_id'))
            ->merge(DB::table('contact_activities')->where('contact_id', $contact->id)->whereIn('kind', ['open_home', 'enquiry'])->whereNotNull('listing_id')->pluck('listing_id'))
            ->merge(DB::table('contact_engagements')->where('contact_id', $contact->id)->where('kind', 'listing_view')->where('created_at', '>=', now()->subDays(90))->pluck('listing_id'))
            ->filter()->unique()->take(6);

        return array_values(DB::table('listings')->whereIn('id', $ids)->get(['street_number', 'street_name', 'suburb_name'])
            ->map(fn ($l): string => trim(trim(($l->street_number ?? '').' '.($l->street_name ?? '')).', '.($l->suburb_name ?? ''), ', '))->all());
    }

    /** @return array{0: int|null, 1: int|null, 2: Contact|null, 3: array<string, mixed>} */
    private function fromConversation(int $id): array
    {
        $c = Conversation::query()->with('listing')->find($id);
        if ($c === null || $c->agency_id === null) {
            return [null, null, null, []];
        }
        $first = DB::table('messages')->where('conversation_id', $c->id)->where('direction', 'in')->orderBy('created_at')->value('body');

        return [(int) $c->agency_id, $c->assigned_to, $c->contact, array_filter(['home' => $c->listing?->displayAddress(), 'message' => is_string($first) ? Str::limit($first, 400) : null, 'channel' => $c->last_channel])];
    }

    /** @return array{0: int|null, 1: int|null, 2: Contact|null, 3: array<string, mixed>} */
    private function fromDeal(int $id): array
    {
        $d = PipelineDeal::query()->withoutGlobalScopes()->find($id);
        if ($d === null) {
            return [null, null, null, []];
        }

        return [(int) $d->agency_id, $d->agent_id, $d->contact_id !== null ? Contact::query()->find($d->contact_id) : null,
            array_filter(['name' => $d->name, 'home' => $d->address, 'source' => $d->source, 'message' => $d->message, 'stage' => $d->stage])];
    }

    /** @return array{0: int|null, 1: int|null, 2: Contact|null, 3: array<string, mixed>} */
    private function fromBooking(int $id): array
    {
        $b = Booking::query()->with('contact')->find($id);
        if ($b === null) {
            return [null, null, null, []];
        }

        return [(int) $b->agency_id, $b->user_id, $b->contact, array_filter(['kind' => $b->kind, 'when' => $b->starts_at->setTimezone('Australia/Sydney')->format('D j M, g:ia'),
            'home' => $b->address, 'notes' => $b->notes])];
    }

    /** @return array{who: string, looked_at: string, asked: string, also_selling: string, next_step: string, draft: string, at: string} */
    private function shape(\stdClass $row): array
    {
        $b = (array) json_decode(is_string($row->brief ?? null) ? $row->brief : '', true);
        $s = fn (string $k): string => is_string($b[$k] ?? null) ? $b[$k] : '';

        return ['who' => $s('who'), 'looked_at' => $s('looked_at'), 'asked' => $s('asked'), 'also_selling' => $s('also_selling'), 'next_step' => $s('next_step'), 'draft' => $s('draft'),
            'at' => Carbon::parse(is_string($row->updated_at ?? null) ? $row->updated_at : 'now')->toIso8601String()];
    }
}
