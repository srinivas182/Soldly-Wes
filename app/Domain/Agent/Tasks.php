<?php

namespace App\Domain\Agent;

use App\Domain\Agent\Models\Task;
use App\Domain\Contact\Models\Contact;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Agents' tasks (Sprint 14.4): one-off or repeating, about a contact, listing or prospect.
 * Completing a repeating task makes the next one.
 */
class Tasks
{
    /**
     * @param  array{title: string, notes?: string|null, due_at?: string|null, repeat?: string|null, about_type?: string|null, about_id?: int|null, user_id?: int|null}  $data
     */
    public function create(int $agencyId, User $by, array $data, string $source = 'agent'): Task
    {
        [$type, $id] = $this->about($agencyId, $data['about_type'] ?? null, isset($data['about_id']) ? (int) $data['about_id'] : null);

        return Task::query()->create([
            'agency_id' => $agencyId, 'user_id' => (int) ($data['user_id'] ?? $by->id), 'created_by' => $by->id, 'title' => trim($data['title']), 'notes' => $data['notes'] ?? null,
            'due_at' => isset($data['due_at']) && $data['due_at'] !== '' ? Carbon::parse($data['due_at'], 'Australia/Sydney')->utc() : null,
            'repeat' => array_key_exists((string) ($data['repeat'] ?? 'none'), Task::REPEATS) ? (string) ($data['repeat'] ?? 'none') : 'none',
            'about_type' => $type, 'about_id' => $id, 'source' => $source,
        ]);
    }

    /** Ticks a task off; a repeating one comes back for its next date. */
    public function complete(Task $task): ?Task
    {
        if ($task->done_at !== null) {
            return null;
        }
        $task->forceFill(['done_at' => now()])->save();
        $next = $task->nextDue();
        if ($next === null) {
            return null;
        }

        return Task::query()->create(array_merge($task->only(['agency_id', 'user_id', 'created_by', 'title', 'notes', 'repeat', 'about_type', 'about_id', 'source']), ['due_at' => $next]));
    }

    public function reopen(Task $task): void
    {
        $task->forceFill(['done_at' => null])->save();
    }

    /**
     * What a task is about, in words, with its link.
     *
     * @return array{label: string, href: string}|null
     */
    public static function describe(Task $task, string $area): ?array
    {
        return match ($task->about_type) {
            'contact' => ($c = Contact::query()->find($task->about_id)) !== null ? ['label' => $c->displayName(), 'href' => "/agency/contacts/{$c->id}"] : null,
            'listing' => ($l = Listing::acrossAgencies()->whereKey((int) $task->about_id)->first()) !== null ? ['label' => $l->displayAddress(), 'href' => "/{$area}/listings/{$l->public_id}/edit"] : null,
            'deal' => ($d = PipelineDeal::query()->withoutGlobalScopes()->whereKey((int) $task->about_id)->first()) !== null ? ['label' => $d->name ?? $d->address ?? 'Prospect', 'href' => "/{$area}/pipeline/{$d->id}"] : null,
            default => null,
        };
    }

    /** @return array{0: string|null, 1: int|null} */
    private function about(int $agencyId, ?string $type, ?int $id): array
    {
        if ($type === null || $type === '' || $id === null) {
            return [null, null];
        }
        $ok = match ($type) {
            'contact' => Contact::query()->where('agency_id', $agencyId)->whereKey($id)->exists(),
            'listing' => Listing::acrossAgencies()->where('agency_id', $agencyId)->whereKey($id)->exists(),
            'deal' => PipelineDeal::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->whereKey($id)->exists(),
            default => false,
        };
        if (! $ok) {
            throw ValidationException::withMessages(['about_id' => 'That record isn’t in your agency.']);
        }

        return [$type, $id];
    }
}
