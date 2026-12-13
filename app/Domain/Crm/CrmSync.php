<?php

namespace App\Domain\Crm;

use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Crm\Connectors\CrmConnector;
use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Crm\Connectors\CrmRejected;
use App\Domain\Crm\Connectors\CrmUnavailable;
use App\Domain\Crm\Models\CrmChange;
use App\Domain\Crm\Models\CrmConflict;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Crm\Models\CrmLink;
use App\Domain\Crm\Models\CrmReview;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The sync engine shared by every CRM (Sprint 14.1).
 *
 * - Changes come in from the CRM (webhooks or polling) and go out from SoldSolo's outbox.
 * - Each link remembers what both sides held at the last sync, so the engine knows which side
 *   changed which field. Different fields changed on each side are both kept.
 * - When both sides changed the same field, the newest change wins and the other value is kept as
 *   a conflict the agency can swap back with one click.
 * - An unsubscribe on either side always wins. Deletions are never copied blindly.
 */
class CrmSync
{
    public function __construct(private readonly CrmConnectors $connectors, private readonly CrmMapper $mapper) {}

    public function connector(CrmConnection $c): CrmConnector
    {
        return $this->connectors->for($c->crm);
    }

    /** Uses one call of the agency's hourly allowance for its CRM. @throws CrmUnavailable */
    public function spend(CrmConnection $c): void
    {
        $limit = min($this->connector($c)->hourlyLimit(), (int) config('crm.agency_hourly', 1200));
        $key = "crm:connection:{$c->id}";
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            throw new CrmUnavailable("Paused for a few minutes to stay within {$this->connector($c)->label()}’s limits. Syncing carries on by itself.");
        }
        RateLimiter::hit($key, 3600);
    }

    // ---- Changes from the CRM -------------------------------------------------------------

    /**
     * Fetches and applies everything changed in the CRM since the last check (everything, on the
     * first sync). Resumes where it stopped if the CRM's limits interrupted it.
     *
     * @return array<string, int>
     */
    public function pull(CrmConnection $c, bool $first = false): array
    {
        $connector = $this->connector($c);
        $started = now();
        $since = $first ? null : $c->cursor;
        $progress = $c->progress ?? [];
        $counts = ['in' => 0];
        foreach ($connector->types() as $type) {
            if ($type === 'note' || ! $c->takesIn($type)) {
                continue;
            }
            $page = (int) ($progress['pages'][$type] ?? 1);
            do {
                $this->spend($c);
                $result = $connector->changes($c, $type, $since, $page);
                foreach ($result['records'] as $record) {
                    $this->apply($c, $record, $first);
                    $counts['in']++;
                }
                $page++;
                $progress['pages'][$type] = $page;
                $progress['done'] = (int) ($progress['done'] ?? 0) + count($result['records']);
                $c->forceFill(['progress' => $progress])->save();
            } while ($result['more']);
            $progress['pages'][$type] = 1;
        }
        unset($progress['pages']);
        $c->forceFill(['progress' => $progress, 'cursor' => $started->copy()->subMinutes(2)->toIso8601String()])->save();
        $this->ok($c);

        return $counts;
    }

    /** Applies one CRM record to SoldSolo. */
    public function apply(CrmConnection $c, CrmRecord $r, bool $first = false): void
    {
        if (! $c->takesIn($r->type)) {
            return;
        }
        $r = self::normalise($r);
        $link = CrmLink::query()->where('crm_connection_id', $c->id)->where('remote_type', $r->type)->where('remote_id', $r->remoteId)->first();
        if ($r->deleted) {
            if ($link !== null) {
                $this->deletedThere($c, $link);
            }

            return;
        }
        if ($r->type === 'note') {
            if ($link === null) {
                $this->noteIn($c, $r, $first);
            }

            return;
        }
        if ($link !== null) {
            $model = $this->mapper->find($link->local_type, $link->local_id);
            if ($model !== null) {
                $this->merge($c, $link, $model, $r);
            }

            return;
        }
        $this->adopt($c, $r, $first);
    }

    /** A CRM record SoldSolo hasn't linked yet: match it to someone, or add it. */
    private function adopt(CrmConnection $c, CrmRecord $r, bool $first): void
    {
        $label = $this->label($r->type, $r->values);
        if ($r->type === 'contact') {
            [$match, $how] = $this->match($c, $r->values);
            if ($how === 'review') {
                $this->review($c, 'match', 'contact', $r->remoteId, $match?->id, null, $r->values, "{$label} in {$this->connector($c)->label()} may be {$match?->displayName()} in ".Brand::name().' (same name). Same person?');

                return;
            }
            if ($match !== null) {
                DB::transaction(function () use ($c, $r, $match, $first, $label): void {
                    $link = new CrmLink(['crm_connection_id' => $c->id, 'local_type' => 'contact', 'local_id' => $match->id, 'remote_type' => 'contact', 'remote_id' => $r->remoteId, 'from_first_sync' => $first]);
                    $this->firstMerge($c, $link, $match, $r, $label);
                });

                return;
            }
        }
        if ($r->type === 'listing' && ! in_array($r->values['status'] ?? 'draft', ['draft', 'active', 'under_offer', 'off_market'], true)) {
            $this->log($c, 'in', 'listing', null, $r->remoteId, $label, null, 'skipped', 'Not for sale now, so it wasn’t added to '.Brand::name().'.');

            return;
        }
        DB::transaction(function () use ($c, $r, $first, $label): void {
            $model = $this->mapper->write($c, $r->type, null, array_intersect_key($r->values, array_flip(CrmMapper::FIELDS[$r->type] ?? [])));
            if ($model === null) {
                return;
            }
            $id = (int) $model->getKey();
            CrmLink::query()->create(['crm_connection_id' => $c->id, 'local_type' => $r->type, 'local_id' => $id, 'remote_type' => $r->type, 'remote_id' => $r->remoteId,
                'local_values' => $this->mapper->values($c, $r->type, $model), 'remote_values' => $r->values, 'from_first_sync' => $first, 'created_locally_by_sync' => true, 'synced_at' => now()]);
            $this->log($c, 'in', $r->type, $id, $r->remoteId, $label, ['created' => true], 'done', 'Added to '.Brand::name().'.', $this->url($r->type, $id));
        });
    }

    /** First time two records are linked: fill the blanks both ways; where both have a value, the newest wins. */
    private function firstMerge(CrmConnection $c, CrmLink $link, Model $model, CrmRecord $r, string $label): void
    {
        $local = $this->mapper->values($c, $r->type, $model);
        $toLocal = [];
        $toRemote = [];
        $conflicts = [];
        foreach (CrmMapper::FIELDS[$r->type] as $f) {
            $lv = $local[$f] ?? null;
            $rv = $r->values[$f] ?? null;
            if ($f === 'opted_out') {
                if ($lv && ! $rv) {
                    $toRemote[$f] = true;
                } elseif ($rv && ! $lv) {
                    $toLocal[$f] = true;
                }

                continue;
            }
            if (self::same($lv, $rv) || self::blank($rv)) {
                if (! self::blank($lv) && self::blank($rv)) {
                    $toRemote[$f] = $lv;
                }

                continue;
            }
            if (self::blank($lv)) {
                $toLocal[$f] = $rv;

                continue;
            }
            $remoteNewer = $r->updatedAt !== null && $model->getAttribute('updated_at') instanceof Carbon && $r->updatedAt->greaterThan($model->getAttribute('updated_at'));
            $remoteNewer ? $toLocal[$f] = $rv : $toRemote[$f] = $lv;
            $conflicts[$f] = [$lv, $rv, $remoteNewer ? 'remote' : 'local'];
        }
        $this->finish($c, $link, $model, $r, $local, $toLocal, $toRemote, $conflicts, $label, merged: true);
    }

    /** A linked record changed in the CRM: merge field by field against what each side last held. */
    private function merge(CrmConnection $c, CrmLink $link, Model $model, CrmRecord $r): void
    {
        $local = $this->mapper->values($c, $r->type, $model);
        $lastL = $link->local_values ?? [];
        $lastR = $link->remote_values ?? [];
        $toLocal = [];
        $toRemote = [];
        $conflicts = [];
        foreach (CrmMapper::FIELDS[$r->type] ?? [] as $f) {
            $lv = $local[$f] ?? null;
            $rv = $r->values[$f] ?? null;
            if ($f === 'opted_out') {
                // An unsubscribe always wins, whichever side is older (Spam Act).
                if ($lv && ! $rv) {
                    $toRemote[$f] = true;
                } elseif ($rv && ! $lv) {
                    $toLocal[$f] = true;
                }

                continue;
            }
            $lc = ! self::same($lv, $lastL[$f] ?? null);
            $rc = ! self::same($rv, $lastR[$f] ?? null);
            if ($rc && ! $lc) {
                $toLocal[$f] = $rv;
            } elseif ($lc && ! $rc) {
                $toRemote[$f] = $lv;
            } elseif ($lc && ! self::same($lv, $rv)) {
                $remoteNewer = $r->updatedAt === null || ! ($model->getAttribute('updated_at') instanceof Carbon) || $r->updatedAt->greaterThanOrEqualTo($model->getAttribute('updated_at'));
                $remoteNewer ? $toLocal[$f] = $rv : $toRemote[$f] = $lv;
                $conflicts[$f] = [$lv, $rv, $remoteNewer ? 'remote' : 'local'];
            }
        }
        DB::transaction(fn () => $this->finish($c, $link, $model, $r, $local, $toLocal, $toRemote, $conflicts, $this->label($r->type, $local + $r->values)));
    }

    /**
     * Saves the merged result on both sides and records it.
     *
     * @param  array<string, mixed>  $local
     * @param  array<string, mixed>  $toLocal
     * @param  array<string, mixed>  $toRemote
     * @param  array<string, array{0: mixed, 1: mixed, 2: string}>  $conflicts
     */
    private function finish(CrmConnection $c, CrmLink $link, Model $model, CrmRecord $r, array $local, array $toLocal, array $toRemote, array $conflicts, string $label, bool $merged = false): void
    {
        if (! $c->sendsOut($r->type)) {
            $toRemote = array_intersect_key($toRemote, ['opted_out' => true]); // an unsubscribe still goes back
        }
        if ($toLocal !== []) {
            $before = array_intersect_key($local, $toLocal);
            $model = $this->mapper->write($c, $r->type, $model, $toLocal) ?? $model;
            $this->log($c, 'in', $r->type, (int) $model->getKey(), $r->remoteId, $label, ['before' => $before, 'after' => $toLocal, 'first' => $link->from_first_sync], 'done',
                $merged ? 'Matched to the same person in '.Brand::name().' and merged.' : 'Updated in '.Brand::name().': '.$this->fieldList(array_keys($toLocal)).'.', $this->url($r->type, (int) $model->getKey()));
        } elseif ($merged) {
            $this->log($c, 'in', $r->type, (int) $model->getKey(), $r->remoteId, $label, ['first' => $link->from_first_sync], 'done', 'Matched to the same person in '.Brand::name().'.', $this->url($r->type, (int) $model->getKey()));
        }
        $remote = array_merge($r->values, $toRemote);
        if ($toRemote !== []) {
            $this->spend($c);
            try {
                $this->connector($c)->save($c, $r->type, $r->remoteId, $toRemote);
                $this->log($c, 'out', $r->type, (int) $model->getKey(), $r->remoteId, $label, ['after' => $toRemote], 'done', 'Updated in '.$this->connector($c)->label().': '.$this->fieldList(array_keys($toRemote)).'.');
            } catch (CrmRejected $e) {
                $remote = $r->values;
                $this->log($c, 'out', $r->type, (int) $model->getKey(), $r->remoteId, $label, ['after' => $toRemote], 'failed', $e->getMessage(), $this->url($r->type, (int) $model->getKey()), ['type' => $r->type, 'id' => (int) $model->getKey()]);
            }
        }
        $link->local_values = $this->mapper->values($c, $r->type, $model);
        $link->remote_values = $remote;
        $link->synced_at = now();
        $link->save();
        foreach ($conflicts as $field => [$lv, $rv, $kept]) {
            CrmConflict::query()->create(['crm_connection_id' => $c->id, 'crm_link_id' => $link->id, 'field' => $field, 'local_value' => self::text($lv), 'remote_value' => self::text($rv), 'kept' => $kept]);
        }
    }

    // ---- Changes from SoldSolo --------------------------------------------------------------

    /** Sends a SoldSolo record's changes to the CRM (creating it there if it's new). */
    public function push(CrmConnection $c, string $type, int $localId): void
    {
        if (! $c->sendsOut($type) || ! in_array($type, $this->connector($c)->types(), true)) {
            return;
        }
        $model = $this->mapper->find($type, $localId);
        if ($model === null) {
            return;
        }
        if ($model instanceof Listing && in_array($model->status, [ListingStatus::Draft, ListingStatus::PendingApproval], true)) {
            return; // listings go to the CRM once they're approved
        }
        if ($model instanceof Contact && $model->merged_into_id !== null) {
            return;
        }
        $values = $this->mapper->values($c, $type, $model);
        $link = CrmLink::query()->where('crm_connection_id', $c->id)->where('local_type', $type)->where('local_id', $localId)->first();
        $label = $this->label($type, $values);
        $changed = $link === null ? array_filter($values, fn ($v) => ! self::blank($v)) : array_filter($values, fn ($v, $f) => ! self::same($v, $link->local_values[$f] ?? null), ARRAY_FILTER_USE_BOTH);
        if ($changed === []) {
            return; // nothing new: this is usually SoldSolo's own save of a CRM change
        }
        $this->spend($c);
        try {
            $remoteId = $this->connector($c)->save($c, $type, $link?->remote_id, $link === null ? $values : $changed);
        } catch (CrmRejected $e) {
            $this->log($c, 'out', $type, $localId, $link?->remote_id, $label, ['after' => $changed], 'failed', $e->getMessage(), $this->url($type, $localId), ['type' => $type, 'id' => $localId]);

            return;
        }
        if ($link === null) {
            CrmLink::query()->create(['crm_connection_id' => $c->id, 'local_type' => $type, 'local_id' => $localId, 'remote_type' => $type, 'remote_id' => $remoteId,
                'local_values' => $values, 'remote_values' => $values, 'from_first_sync' => $c->status === 'syncing', 'synced_at' => now()]);
        } else {
            $link->forceFill(['local_values' => $values, 'remote_values' => array_merge($link->remote_values ?? [], $changed), 'synced_at' => now()])->save();
        }
        $this->log($c, 'out', $type, $localId, $remoteId, $label, ['after' => $changed], 'done', $link === null ? 'Added to '.$this->connector($c)->label().'.' : 'Updated in '.$this->connector($c)->label().': '.$this->fieldList(array_keys($changed)).'.');
    }

    /**
     * Something that happened in SoldSolo (an enquiry, an open-home visit, an offer, a sale) goes into
     * the CRM as a note on the person and, when the CRM has it, the listing.
     */
    public function activity(CrmConnection $c, ?Contact $contact, ?Listing $listing, string $body): void
    {
        if (! $c->sendsOut('activity') || ! in_array('note', $this->connector($c)->types(), true)) {
            return;
        }
        $targets = [];
        if ($contact !== null && $c->sendsOut('contact')) {
            $this->push($c, 'contact', $contact->id);
            $targets[] = ['contact', $this->mapper->remoteId($c, 'contact', $contact->id)];
        }
        if ($listing !== null) {
            $targets[] = ['listing', $this->mapper->remoteId($c, 'listing', $listing->id)];
        }
        foreach ($targets as [$type, $remoteId]) {
            if ($remoteId === null) {
                continue;
            }
            $this->spend($c);
            try {
                $this->connector($c)->save($c, 'note', null, ['about_type' => $type, 'about' => $remoteId, 'body' => $body, 'at' => now()->toIso8601String(), 'kind' => 'note']);
                $this->log($c, 'out', 'note', null, $remoteId, Str::limit($body, 120), null, 'done', 'Note added to the '.($type === 'listing' ? 'listing' : 'contact').' in '.$this->connector($c)->label().'.');
            } catch (CrmRejected $e) {
                $this->log($c, 'out', 'note', null, $remoteId, Str::limit($body, 120), null, 'failed', $e->getMessage());
            }
        }
    }

    /** A pipeline note goes to the CRM as a note on the prospect. */
    public function pushNote(CrmConnection $c, PipelineActivity $activity): void
    {
        if (! $c->sendsOut('note') || CrmLink::query()->where('crm_connection_id', $c->id)->where('local_type', 'note')->where('local_id', $activity->id)->exists()) {
            return;
        }
        $about = $this->mapper->remoteId($c, 'deal', $activity->pipeline_deal_id);
        if ($about === null || ! in_array('note', $this->connector($c)->types(), true)) {
            return;
        }
        $this->spend($c);
        $remoteId = $this->connector($c)->save($c, 'note', null, $this->mapper->values($c, 'note', $activity));
        CrmLink::query()->create(['crm_connection_id' => $c->id, 'local_type' => 'note', 'local_id' => $activity->id, 'remote_type' => 'note', 'remote_id' => $remoteId !== '' ? $remoteId : 'soldly-'.$activity->id, 'synced_at' => now()]);
    }

    /** A contact deleted in SoldSolo stays in the CRM until the agency decides (APP 13 requests included). */
    public function deletedHere(CrmConnection $c, string $type, int $localId): void
    {
        $link = CrmLink::query()->where('crm_connection_id', $c->id)->where('local_type', $type)->where('local_id', $localId)->first();
        if ($link === null || ($link->remote_values['_deleted'] ?? false)) {
            return;
        }
        $name = $this->label($type, $link->local_values ?? []);
        $this->review($c, 'deleted', $type, $link->remote_id, $localId, 'local', $link->remote_values, "{$name} was deleted in ".Brand::name()." but is still in {$this->connector($c)->label()}. If this was a request to delete their details, delete them there too.");
    }

    /** Deleted in the CRM: archived in SoldSolo (it can be restored) and listed for review. */
    private function deletedThere(CrmConnection $c, CrmLink $link): void
    {
        $model = $this->mapper->find($link->local_type, $link->local_id);
        $name = $this->label($link->local_type, $link->local_values ?? []);
        $link->forceFill(['remote_values' => array_merge($link->remote_values ?? [], ['_deleted' => true])])->save();
        if ($model instanceof Contact) {
            $model->delete();
        }
        $this->review($c, 'deleted', $link->local_type, $link->remote_id, $link->local_id, 'remote', $link->remote_values,
            $model instanceof Contact ? "{$name} was deleted in {$this->connector($c)->label()}, so it’s archived in ".Brand::name().'. Restore it if that was a mistake.' : "{$name} was deleted in {$this->connector($c)->label()}. It’s unchanged in ".Brand::name().'.');
        $this->log($c, 'in', $link->local_type, $link->local_id, $link->remote_id, $name, null, 'done', $model instanceof Contact ? 'Deleted in the CRM: archived in '.Brand::name().'.' : 'Deleted in the CRM: listed for review.');
    }

    private function noteIn(CrmConnection $c, CrmRecord $r, bool $first): void
    {
        $about = (string) ($r->values['about'] ?? '');
        $type = (string) ($r->values['about_type'] ?? 'contact');
        $localId = $about !== '' ? $this->mapper->localId($c, $type, $about) : null;
        if ($localId === null) {
            return;
        }
        $body = trim((string) ($r->values['body'] ?? ''));
        if ($type === 'deal') {
            $note = PipelineActivity::withoutEvents(fn () => PipelineActivity::query()->create(['pipeline_deal_id' => $localId, 'kind' => array_key_exists((string) ($r->values['kind'] ?? ''), PipelineActivity::KINDS) ? $r->values['kind'] : 'note',
                'body' => $body, 'happened_at' => isset($r->values['at']) ? Carbon::parse((string) $r->values['at']) : now()]));
            CrmLink::query()->create(['crm_connection_id' => $c->id, 'local_type' => 'note', 'local_id' => $note->id, 'remote_type' => 'note', 'remote_id' => $r->remoteId, 'from_first_sync' => $first, 'created_locally_by_sync' => true, 'synced_at' => now()]);
        } elseif ($type === 'contact' && ($contact = Contact::query()->find($localId)) !== null) {
            $stamp = (isset($r->values['at']) ? Carbon::parse((string) $r->values['at']) : now())->timezone('Australia/Sydney')->format('j M Y');
            $contact->forceFill(['notes' => trim(($contact->notes ?? '')."\n\n{$stamp} ({$this->connector($c)->label()}): {$body}")])->saveQuietly();
            CrmLink::query()->create(['crm_connection_id' => $c->id, 'local_type' => 'contact_note', 'local_id' => crc32($r->remoteId), // the note lives in the contact's notes
                'remote_type' => 'note', 'remote_id' => $r->remoteId, 'from_first_sync' => $first, 'synced_at' => now()]);
        }
    }

    // ---- Matching people --------------------------------------------------------------------

    /**
     * Same email, then same mobile; a name-only match goes to review, never merged automatically.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: Contact|null, 1: string}
     */
    public function match(CrmConnection $c, array $values): array
    {
        $linked = CrmLink::query()->where('crm_connection_id', $c->id)->where('local_type', 'contact')->pluck('local_id');
        $base = fn () => Contact::query()->where('agency_id', $c->agency_id)->whereNull('merged_into_id')->whereNotIn('id', $linked);
        $email = is_string($values['email'] ?? null) ? strtolower(trim($values['email'])) : '';
        if ($email !== '' && ($m = $base()->whereRaw('lower(email) = ?', [$email])->first()) !== null) {
            return [$m, 'email'];
        }
        $mobile = Phone::normalise(is_string($values['mobile'] ?? null) ? $values['mobile'] : null);
        if ($mobile !== null && ($m = $base()->where('mobile', $mobile)->first()) !== null) {
            return [$m, 'mobile'];
        }
        $name = is_string($values['name'] ?? null) ? trim($values['name']) : '';
        if ($name !== '' && ($m = $base()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()) !== null) {
            return [$m, 'review'];
        }

        return [null, 'new'];
    }

    // ---- Health and log ---------------------------------------------------------------------

    public function ok(CrmConnection $c): void
    {
        $c->forceFill(['last_success_at' => now(), 'failing_since' => null, 'alerted_at' => null, 'last_error' => null,
            'status' => $c->status === 'failing' ? 'active' : $c->status])->save();
    }

    public function failing(CrmConnection $c, string $message): void
    {
        $c->forceFill(['failing_since' => $c->failing_since ?? now(), 'last_error' => Str::limit($message, 490), 'status' => $c->status === 'active' ? 'failing' : $c->status])->save();
    }

    /**
     * @param  array<string, mixed>|null  $fields
     * @param  array<string, mixed>|null  $retry
     */
    public function log(CrmConnection $c, string $direction, string $type, ?int $localId, ?string $remoteId, string $label, ?array $fields, string $result, string $message, ?string $fixUrl = null, ?array $retry = null): CrmChange
    {
        return CrmChange::query()->create(['crm_connection_id' => $c->id, 'direction' => $direction, 'record_type' => $type, 'local_id' => $localId, 'remote_id' => $remoteId,
            'label' => Str::limit($label, 185), 'fields' => $fields, 'result' => $result, 'message' => Str::limit($message, 490), 'fix_url' => $fixUrl, 'retry' => $retry]);
    }

    /** @param  array<string, mixed>|null  $values */
    private function review(CrmConnection $c, string $kind, string $type, ?string $remoteId, ?int $localId, ?string $side, ?array $values, string $summary): void
    {
        $exists = CrmReview::query()->where('crm_connection_id', $c->id)->where('kind', $kind)->where('record_type', $type)->where('remote_id', $remoteId)->whereNull('resolved_at')->exists();
        if (! $exists) {
            CrmReview::query()->create(['crm_connection_id' => $c->id, 'kind' => $kind, 'record_type' => $type, 'remote_id' => $remoteId, 'local_id' => $localId, 'side' => $side, 'remote_values' => $values, 'summary' => Str::limit($summary, 295)]);
        }
    }

    /** @param  array<string, mixed>  $values */
    public function label(string $type, array $values): string
    {
        return match ($type) {
            'contact' => 'Contact: '.($values['name'] ?? $values['email'] ?? 'no name'),
            'listing' => 'Listing: '.trim(($values['street_number'] ?? '').' '.($values['street_name'] ?? '').', '.($values['suburb_name'] ?? ''), ' ,'),
            'deal' => 'Prospect: '.($values['name'] ?? $values['address'] ?? 'no name'),
            'task' => 'Task: '.($values['title'] ?? ''),
            default => ucfirst($type),
        };
    }

    public function url(string $type, int $id): ?string
    {
        return match ($type) {
            'contact' => "/agency/contacts/{$id}",
            'listing' => ($public = Listing::acrossAgencies()->whereKey($id)->value('public_id')) !== null ? "/agency/listings/{$public}/edit" : null,
            'deal' => "/agency/pipeline/{$id}",
            default => null,
        };
    }

    /** @param  list<string>  $fields */
    private function fieldList(array $fields): string
    {
        $names = ['opted_out' => 'unsubscribed', 'owner' => 'agent', 'price_min' => 'price', 'price_max' => 'top of price range', 'price_display' => 'price wording', 'suburb_name' => 'suburb', 'street_name' => 'street', 'expected_price' => 'expected price'];

        return implode(', ', array_map(fn (string $f) => $names[$f] ?? str_replace('_', ' ', $f), $fields));
    }

    /** Emails in lower case and mobiles as +61…, so the same person compares as the same. */
    private static function normalise(CrmRecord $r): CrmRecord
    {
        $v = $r->values;
        if (array_key_exists('email', $v)) {
            $v['email'] = is_string($v['email']) && trim($v['email']) !== '' ? strtolower(trim($v['email'])) : null;
        }
        if (array_key_exists('mobile', $v)) {
            $v['mobile'] = Phone::normalise(is_string($v['mobile']) ? $v['mobile'] : null);
        }

        return new CrmRecord($r->type, $r->remoteId, $v, $r->updatedAt, $r->deleted);
    }

    public static function same(mixed $a, mixed $b): bool
    {
        if (self::blank($a) && self::blank($b)) {
            return true;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a === (float) $b;
        }
        if (is_string($a) && is_string($b)) {
            return trim($a) === trim($b);
        }

        return $a === $b;
    }

    public static function blank(mixed $v): bool
    {
        return $v === null || $v === '' || $v === [];
    }

    private static function text(mixed $v): ?string
    {
        return $v === null ? null : (is_bool($v) ? ($v ? 'yes' : 'no') : (is_scalar($v) ? (string) $v : (string) json_encode($v)));
    }
}
