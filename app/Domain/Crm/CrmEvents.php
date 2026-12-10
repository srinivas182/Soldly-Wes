<?php

namespace App\Domain\Crm;

use App\Domain\Agent\Models\Task;
use App\Domain\Contact\Models\Contact;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Shared\Outbox\Outbox;
use Illuminate\Database\Eloquent\Model;

/**
 * Outbox events for contacts, prospects and pipeline notes, written only for agencies that sync
 * with a CRM (Sprint 14.1). Listings, enquiries, offers and sales already have their events.
 */
class CrmEvents
{
    public function saved(Model $model): void
    {
        [$type, $agencyId, $id] = $this->describe($model);
        if ($type === null || $agencyId === null || ! $this->syncing($agencyId)) {
            return;
        }
        if ($model instanceof Contact) {
            $relevant = array_intersect(array_keys($model->getChanges()), ['name', 'email', 'mobile', 'kind', 'opted_out_at', 'owner_user_id']);
            if (! $model->wasRecentlyCreated && $relevant === []) {
                return;
            }
        }
        if ($model instanceof PipelineActivity && ! $model->wasRecentlyCreated) {
            return;
        }
        app(Outbox::class)->record($type === 'note' ? 'pipeline_activity' : $type, $id, $type === 'note' ? 'note.added' : "{$type}.changed", [], $agencyId);
    }

    public function deleted(Model $model): void
    {
        [$type, $agencyId, $id] = $this->describe($model);
        if ($type === 'contact' && $agencyId !== null && $this->syncing($agencyId)) {
            app(Outbox::class)->record('contact', $id, 'contact.deleted', [], $agencyId);
        }
    }

    /** @return array{0: string|null, 1: int|null, 2: int} */
    private function describe(Model $model): array
    {
        return match (true) {
            $model instanceof Contact => ['contact', $model->agency_id, $model->id],
            $model instanceof PipelineDeal => ['deal', $model->agency_id, $model->id],
            $model instanceof Task => ['task', $model->agency_id, $model->id],
            $model instanceof PipelineActivity => ['note', PipelineDeal::query()->withoutGlobalScopes()->whereKey($model->pipeline_deal_id)->value('agency_id'), $model->id],
            default => [null, null, 0],
        };
    }

    private function syncing(int $agencyId): bool
    {
        return CrmConnection::query()->where('agency_id', $agencyId)->whereIn('status', CrmConnection::LIVE)->exists();
    }
}
