<?php

namespace App\Domain\Copilot;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agent\Tasks;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Workspace\ContactAccess;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\NextSteps;
use App\Domain\Leads\Pipeline;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ask Soldly acts on the CRM (Sprint 50.10): "make Alex Buyer a seller prospect for 12 Smith Street", "move Kim and
 * Lee to Appraised", "mark Daniel Ross lost, went with another agent", "add a task to call Sophie on Friday", "who's
 * overdue today?". The request is understood, matched to the right person, and shown as a confirm card; nothing
 * changes until the person presses Do it. Agents act on their own prospects, principals and admins on the agency's,
 * assistants add notes and tasks only. Every change is audit-logged and marked "via Ask Soldly" on the timeline.
 */
final class CrmActions
{
    public const KINDS = ['make_prospect', 'move', 'mark_lost', 'add_task', 'add_note', 'overdue'];

    public function __construct(private readonly CurrentAgency $current, private readonly ContactAccess $contacts, private readonly AuditLogger $audit) {}

    /** Whether a question reads like a request to change something, so it's worth understanding as one. */
    public static function looksLikeAction(string $text): bool
    {
        return preg_match('/^\s*(please\s+)?(move|make|turn|add|create|mark|set|put|log|note|remind)\b|\b(who|what)(\'s|’s| is| are)\s+(overdue|late)\b|\boverdue (today|this week)\b/i', $text) === 1;
    }

    /**
     * Matches what was asked to the person's own records and returns the confirm card, kept on the request.
     *
     * @param  array<string, mixed>  $intent  the AI's reading of the request
     * @return array{kind: string, summary: string, choices: list<array{id: int, label: string}>, done: bool, results?: list<array{label: string, detail: string|null, href: string|null}>}
     */
    public function propose(User $user, string $area, CopilotRequest $request, array $intent): array
    {
        $kind = is_string($intent['action'] ?? null) && in_array($intent['action'], self::KINDS, true) ? (string) $intent['action'] : null;
        if ($kind === null) {
            throw ValidationException::withMessages(['question' => 'I couldn’t tell what to change. Try “move Kim Park to Appraised” or “add a task to call Sophie on Friday”.']);
        }
        if ($kind !== 'overdue' && ! $this->may($kind)) {
            throw ValidationException::withMessages(['question' => 'Assistants can add notes and tasks. Ask the agent or your principal to move or add prospects.']);
        }
        $who = trim((string) ($intent['who'] ?? ''));

        if ($kind === 'overdue') {
            $rows = $this->deals($user, $area)->whereNotIn('stage', ['lost', 'settled'])->whereNotNull('next_action_at')
                ->where('next_action_at', '<=', now('Australia/Sydney')->endOfDay()->utc())->orderBy('next_action_at')->limit(25)->get();
            $card = ['kind' => 'overdue', 'summary' => $rows->isEmpty() ? 'Nothing is overdue. Nice work.' : $rows->count().' '.Str::plural('prospect', $rows->count()).' due or overdue today.',
                'choices' => [], 'done' => true, 'results' => array_values($rows->map(fn (PipelineDeal $d) => ['label' => $d->name, 'detail' => trim(($d->next_action ?? '').($d->next_action_at !== null ? ', '.$d->next_action_at->setTimezone('Australia/Sydney')->format('D j M') : '')),
                    'href' => "/{$area}/pipeline?deal={$d->id}"])->all())];
            $this->remember($request, $card, []);

            return $card;
        }

        $target = $kind === 'make_prospect' || ($kind === 'add_task' && ! $this->dealMatches($user, $area, $who)) ? 'contact' : 'deal';
        $matches = $target === 'deal' ? $this->findDeals($user, $area, $who) : $this->findContacts($user, $who);
        if ($matches === []) {
            throw ValidationException::withMessages(['question' => $who === '' ? 'Who is it about? Say their name.' : "I couldn’t find {$who} in your ".($target === 'deal' ? 'pipeline' : 'contacts').'.']);
        }

        $stage = is_string($intent['stage'] ?? null) && array_key_exists($intent['stage'], PipelineDeal::STAGES) ? (string) $intent['stage'] : null;
        $address = trim((string) ($intent['address'] ?? ''));
        $due = is_string($intent['due'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $intent['due']) === 1 ? (string) $intent['due'] : null;
        $params = ['target' => $target, 'stage' => $stage, 'reason' => trim((string) ($intent['reason'] ?? '')), 'task' => trim((string) ($intent['task'] ?? '')),
            'note' => trim((string) ($intent['note'] ?? '')), 'address' => $address, 'due' => $due];

        $name = count($matches) === 1 ? $matches[0]['label'] : $who;
        $summary = match ($kind) {
            'make_prospect' => $address === '' ? throw ValidationException::withMessages(['question' => "Which home might {$name} sell? Add the address, for example “… for 12 Smith Street”."])
                : "Make {$name} a seller prospect for {$address}, in New lead.",
            'move' => $stage === null ? throw ValidationException::withMessages(['question' => 'Which stage? For example “to Appraised”.'])
                : ($stage === 'lost' ? "Mark {$name} as lost." : "Move {$name} to ".PipelineDeal::STAGES[$stage].'.'),
            'mark_lost' => "Mark {$name} as lost".($params['reason'] !== '' ? ": {$params['reason']}." : '.'),
            'add_task' => "Add a task for {$name}: ".($params['task'] !== '' ? $params['task'] : 'Follow up')
                .($due !== null ? ', '.Carbon::parse($due)->format('l j M') : '').'.',
            default => "Add a note to {$name}: ".($params['note'] !== '' ? $params['note'] : (string) ($intent['text'] ?? '')).'.',
        };
        if ($kind === 'move' && $stage === 'lost') {
            $kind = 'mark_lost';
        }
        $card = ['kind' => $kind, 'summary' => $summary, 'choices' => count($matches) > 1 ? $matches : [], 'done' => false];
        $this->remember($request, $card, ['params' => $params, 'ids' => array_column($matches, 'id')]);

        return $card;
    }

    /**
     * Does what the card said, once the person pressed Do it (and picked who, when more than one matched).
     *
     * @return array{done: string, href: string|null}
     */
    public function confirm(User $user, string $area, CopilotRequest $request, ?int $choice): array
    {
        $action = (array) ($request->meta['action'] ?? []);
        abort_if(($action['done'] ?? true) === true || ($action['confirmed'] ?? false) === true, 422);
        $kind = (string) $action['kind'];
        abort_unless($this->may($kind), 403);
        $ids = array_map('intval', (array) ($action['ids'] ?? []));
        $id = count($ids) === 1 ? $ids[0] : ($choice !== null && in_array($choice, $ids, true) ? $choice : null);
        if ($id === null) {
            throw ValidationException::withMessages(['choice' => 'Choose who you mean.']);
        }
        $p = (array) ($action['params'] ?? []);
        $pipeline = app(Pipeline::class);

        if ($p['target'] === 'contact') {
            $contact = $this->contacts->visible($user, $this->current->get() ?? abort(404))->findOrFail($id);
            if ($kind === 'make_prospect') {
                $deal = PipelineDeal::query()->create(['agency_id' => (int) $this->current->id(), 'agent_id' => $user->id, 'contact_id' => $contact->id, 'name' => $contact->displayName(),
                    'email' => $contact->email, 'phone' => $contact->mobile, 'address' => (string) $p['address'], 'source' => 'manual', 'stage' => 'new']);
                $next = app(NextSteps::class)->suggest($deal);
                $deal->forceFill(['stage_changed_at' => now(), 'first_contacted_at' => now(), 'next_action' => $next['text'] ?? null, 'next_action_at' => $next['at'] ?? null])->save();
                $pipeline->activity($deal, $user, 'note', 'Added to the pipeline'.self::via());
                $done = ['done' => "{$deal->name} is in your pipeline.", 'href' => "/{$area}/pipeline?deal={$deal->id}"];
            } else {
                $this->task($user, (string) $p['task'], $p['due'] ?? null, 'contact', $contact->id);
                $done = ['done' => 'Task added.', 'href' => "/{$area}/contacts/{$contact->id}"];
            }
            $this->log($request, $user, $kind, ['contact_id' => $contact->id]);

            return $done;
        }

        $deal = $this->deals($user, $area)->findOrFail($id);
        match ($kind) {
            'move' => $pipeline->move($deal, (string) $p['stage'], $user),
            'mark_lost' => $pipeline->move($deal, 'lost', $user, ($p['reason'] ?? '') !== '' ? (string) $p['reason'].self::via() : 'Marked lost'.self::via()),
            'add_task' => $this->task($user, (string) $p['task'], $p['due'] ?? null, 'deal', $deal->id),
            'add_note' => $pipeline->activity($deal, $user, 'note', (string) $p['note'].self::via()),
            default => abort(422),
        };
        if ($kind === 'move') {
            $pipeline->activity($deal, $user, 'note', 'Moved to '.PipelineDeal::STAGES[(string) $p['stage']].self::via());
        }
        $this->log($request, $user, $kind, ['deal_id' => $deal->id]);

        return ['done' => match ($kind) {
            'move' => "{$deal->name} is now in ".PipelineDeal::STAGES[(string) $p['stage']].'.',
            'mark_lost' => "{$deal->name} is marked lost.",
            'add_task' => 'Task added.',
            default => 'Note added.',
        }, 'href' => "/{$area}/pipeline?deal={$deal->id}"];
    }

    private function may(string $kind): bool
    {
        return $this->current->role() !== AgencyRole::Assistant || in_array($kind, ['add_task', 'add_note', 'overdue'], true);
    }

    /** @return Builder<PipelineDeal> */
    private function deals(User $user, string $area): Builder
    {
        $query = PipelineDeal::query()->where('agency_id', (int) $this->current->id());
        if ($area === 'agent' || $this->current->role() === AgencyRole::Agent) {
            $query->where('agent_id', $user->id);
        }

        return $query;
    }

    private function dealMatches(User $user, string $area, string $who): bool
    {
        return $this->findDeals($user, $area, $who) !== [];
    }

    /** @return list<array{id: int, label: string}> */
    private function findDeals(User $user, string $area, string $who): array
    {
        if ($who === '') {
            return [];
        }
        $rows = $this->deals($user, $area)->whereNotIn('stage', ['lost', 'settled'])->whereRaw('lower(name) like ?', ['%'.mb_strtolower($who).'%'])->limit(5)->get();
        if ($rows->isEmpty() && str_contains($who, ' ')) {
            $rows = $this->deals($user, $area)->whereNotIn('stage', ['lost', 'settled'])->whereRaw('lower(name) like ?', ['%'.mb_strtolower(Str::afterLast($who, ' ')).'%'])->limit(5)->get();
        }

        return array_values($rows->map(fn (PipelineDeal $d) => ['id' => $d->id, 'label' => "{$d->name}, {$d->address}"])->all());
    }

    /** @return list<array{id: int, label: string}> */
    private function findContacts(User $user, string $who): array
    {
        if ($who === '') {
            return [];
        }
        $rows = $this->contacts->visible($user, $this->current->get() ?? abort(404))->whereNull('merged_into_id')->whereRaw('lower(name) like ?', ['%'.mb_strtolower($who).'%'])->limit(5)->get();

        return array_values($rows->map(fn (Contact $c) => ['id' => $c->id, 'label' => $c->displayName().($c->email !== null ? " ({$c->email})" : '')])->all());
    }

    private function task(User $user, string $title, ?string $due, string $type, int $id): void
    {
        app(Tasks::class)->create((int) $this->current->id(), $user, ['title' => mb_substr($title !== '' ? $title : 'Follow up', 0, 200),
            'due_at' => $due !== null ? $due.' 09:00' : null, 'about_type' => $type, 'about_id' => $id], 'copilot');
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $extra
     */
    private function remember(CopilotRequest $request, array $card, array $extra): void
    {
        $request->forceFill(['answer' => $card['summary'], 'meta' => [...($request->meta ?? []), 'action' => [...$card, ...$extra]]])->save();
    }

    /** @param  array<string, int>  $about */
    private function log(CopilotRequest $request, User $user, string $kind, array $about): void
    {
        $request->forceFill(['outcome' => 'used', 'meta' => [...($request->meta ?? []), 'action' => [...(array) ($request->meta['action'] ?? []), 'confirmed' => true]]])->save();
        $this->audit->log('copilot.crm_action', $request, [], ['kind' => $kind, ...$about, 'via' => 'Ask '.Brand::name()], $user);
    }

    /** How a change made through Ask {brand} is labelled on the timeline. */
    private static function via(): string
    {
        return ' (via Ask '.Brand::name().')';
    }
}
