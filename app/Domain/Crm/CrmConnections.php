<?php

namespace App\Domain\Crm;

use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Crm\Connectors\CrmRejected;
use App\Domain\Crm\Connectors\CrmUnavailable;
use App\Domain\Crm\Jobs\RunCrmSync;
use App\Domain\Crm\Models\CrmChange;
use App\Domain\Crm\Models\CrmConflict;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Crm\Models\CrmLink;
use App\Domain\Crm\Models\CrmReview;
use App\Domain\Crm\Models\CrmUserLink;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Setting up and looking after an agency's CRM connection (Sprint 14.1): connect, match staff,
 * choose directions, preview and run the first sync, undo it within 7 days, re-check, send failed
 * changes again, and settle conflicts and reviews.
 */
class CrmConnections
{
    public const UNDO_DAYS = 7;

    public function __construct(private readonly CrmSync $sync, private readonly CrmMapper $mapper, private readonly AuditLogger $audit) {}

    /**
     * Checks the details with the CRM and saves the connection, with staff matched by email.
     *
     * @param  array<string, string>  $credentials
     */
    public function connect(Agency $agency, string $crm, array $credentials, ?int $officeId, User $by): CrmConnection
    {
        $existing = CrmConnection::query()->where('agency_id', $agency->id)->where('office_id', $officeId)->where('status', '!=', 'disconnected')->first();
        if ($existing !== null && $existing->crm !== $crm) {
            throw ValidationException::withMessages(['crm' => 'Disconnect '.$this->sync->connector($existing)->label().' first. An office syncs with one CRM.']);
        }
        $connection = $existing ?? new CrmConnection(['agency_id' => $agency->id, 'office_id' => $officeId, 'crm' => $crm, 'directions' => CrmConnection::DEFAULT_DIRECTIONS]);
        $connection->forceFill(['credentials' => $credentials, 'connected_by' => $by->id]);
        $connection->uuid ??= (string) Str::uuid(); // the connection's own webhook address (Rex)
        if (! $this->sync->connector($connection)->available()) {
            throw ValidationException::withMessages(['crm' => $this->sync->connector($connection)->label().' is available soon. We’re waiting for access from them and will let you know.']);
        }
        try {
            $check = $this->sync->connector($connection)->check($connection);
            $users = $this->sync->connector($connection)->users($connection);
        } catch (CrmRejected|CrmUnavailable $e) {
            throw ValidationException::withMessages(['credentials' => $e->getMessage()]);
        }
        if ($check['missing'] !== []) {
            throw ValidationException::withMessages(['credentials' => 'Connected, but '.Brand::name().' can’t see '.implode(' or ', $check['missing']).'. Tick them for '.Brand::name().' in your CRM and try again.']);
        }
        DB::transaction(function () use ($connection, $check, $users, $agency): void {
            $connection->forceFill(['account_name' => $check['account'], 'remote_account_id' => $check['id'], 'scopes' => $check['scopes'],
                'status' => in_array($connection->status, ['active', 'syncing', 'failing'], true) ? $connection->status : 'setup', 'last_error' => null])->save();
            $members = User::query()->whereHas('agencies', fn ($q) => $q->where('agencies.id', $agency->id))->get(['users.id', 'users.email'])
                ->mapWithKeys(fn (User $u) => [strtolower($u->email) => $u->id]);
            foreach ($users as $u) {
                $link = CrmUserLink::query()->firstOrNew(['crm_connection_id' => $connection->id, 'remote_id' => $u['id']]);
                $link->fill(['name' => $u['name'], 'email' => $u['email']]);
                $link->user_id ??= $u['email'] !== null ? ($members[$u['email']] ?? null) : null;
                $link->save();
            }
        });
        $this->audit->log('crm.connected', $connection, [], ['crm' => $crm, 'account' => $check['account']], $by);

        return $connection;
    }

    /** @param  array<string, int|null>  $links  CRM user ID => SoldSolo user ID */
    public function staff(CrmConnection $c, array $links, Agency $agency): void
    {
        $members = User::query()->whereHas('agencies', fn ($q) => $q->where('agencies.id', $agency->id))->pluck('users.id')->all();
        foreach ($links as $remoteId => $userId) {
            CrmUserLink::query()->where('crm_connection_id', $c->id)->where('remote_id', (string) $remoteId)
                ->update(['user_id' => $userId !== null && in_array((int) $userId, $members, true) ? (int) $userId : null]);
        }
    }

    /** @param  array<string, string>  $directions */
    public function directions(CrmConnection $c, array $directions, User $by): void
    {
        $allowed = ['contact' => ['both', 'to_crm', 'from_crm', 'off'], 'listing' => ['to_crm', 'from_crm', 'off'], 'deal' => ['both', 'to_crm', 'from_crm', 'off'], 'note' => ['both', 'to_crm', 'from_crm', 'off'], 'activity' => ['to_crm', 'off'], 'task' => ['both', 'to_crm', 'from_crm', 'off'], 'listing_loop' => ['eagle', 'soldly']];
        $next = $c->directions ?? CrmConnection::DEFAULT_DIRECTIONS;
        foreach ($directions as $type => $way) {
            if (isset($allowed[$type]) && in_array($way, $allowed[$type], true)) {
                $next[$type] = $way;
            }
        }
        $this->audit->log('crm.directions', $c, $c->directions ?? [], $next, $by);
        $c->forceFill(['directions' => $next])->save();
    }

    /** Counts what the first sync would do, without changing anything. */
    public function preview(CrmConnection $c): void
    {
        $c->forceFill(['status' => 'previewing', 'preview' => null])->save();
        RunCrmSync::dispatch($c->id, 'preview');
    }

    /** Called by RunCrmSync. */
    public function runPreview(CrmConnection $c): void
    {
        $connector = $this->sync->connector($c);
        $counts = ['new' => 0, 'merge' => 0, 'review' => 0, 'listings_in' => 0, 'out' => 0];
        $reviews = [];
        $seen = [];
        foreach (['contact', 'listing'] as $type) {
            if (! in_array($type, $connector->types(), true) || ! $c->takesIn($type)) {
                continue;
            }
            $page = 1;
            do {
                $this->sync->spend($c);
                $result = $connector->changes($c, $type, null, $page++);
                foreach ($result['records'] as $r) {
                    if ($type === 'listing') {
                        $counts['listings_in'] += in_array($r->values['status'] ?? 'draft', ['draft', 'active', 'under_offer', 'off_market'], true) ? 1 : 0;

                        continue;
                    }
                    [$match, $how] = $this->sync->match($c, $r->values);
                    if ($match !== null && isset($seen[$match->id])) {
                        $how = 'review';
                    }
                    if ($match !== null) {
                        $seen[$match->id] = true;
                    }
                    $key = $how === 'new' ? 'new' : ($how === 'review' ? 'review' : 'merge');
                    $counts[$key]++;
                    if ($key === 'review' && count($reviews) < 20) {
                        $reviews[] = ['crm' => (string) ($r->values['name'] ?? ''), 'soldly' => $match?->displayName()];
                    }
                }
            } while ($result['more']);
        }
        if ($c->sendsOut('contact')) {
            $counts['out'] = max(0, Contact::query()->where('agency_id', $c->agency_id)->whereNull('merged_into_id')->count() - $counts['merge']);
        }
        $c->forceFill(['status' => 'previewed', 'preview' => ['counts' => $counts, 'reviews' => $reviews, 'at' => now()->toIso8601String()]])->save();
    }

    public function start(CrmConnection $c, User $by): void
    {
        if (! in_array($c->status, ['previewed', 'setup', 'paused'], true)) {
            throw ValidationException::withMessages(['sync' => 'The first sync has already started.']);
        }
        $c->forceFill(['status' => 'syncing', 'progress' => ['phase' => 'in', 'done' => 0]])->save();
        $this->audit->log('crm.first_sync', $c, [], ['preview' => $c->preview['counts'] ?? null], $by);
        RunCrmSync::dispatch($c->id, 'first');
    }

    /** Called by RunCrmSync: everything in from the CRM, then SoldSolo's records out. Resumable. */
    public function runFirst(CrmConnection $c): void
    {
        $progress = $c->progress ?? [];
        if (($progress['phase'] ?? 'in') === 'in') {
            $this->sync->pull($c, first: true);
            $progress = array_merge($c->progress ?? [], ['phase' => 'out']);
            $c->forceFill(['progress' => $progress])->save();
        }
        if ($c->sendsOut('contact')) {
            $linked = CrmLink::query()->where('crm_connection_id', $c->id)->where('local_type', 'contact')->pluck('local_id');
            Contact::query()->where('agency_id', $c->agency_id)->whereNull('merged_into_id')->whereNotIn('id', $linked)->orderBy('id')
                ->each(fn (Contact $contact) => $this->sync->push($c, 'contact', $contact->id));
        }
        if ($c->sendsOut('listing')) {
            $linked = CrmLink::query()->where('crm_connection_id', $c->id)->where('local_type', 'listing')->pluck('local_id');
            Listing::acrossAgencies()->where('agency_id', $c->agency_id)->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value, ListingStatus::OffMarket->value])
                ->whereNotIn('id', $linked)->orderBy('id')->each(fn (Listing $l) => $this->sync->push($c, 'listing', $l->id));
        }
        if ($c->sendsOut('deal') && in_array('deal', $this->sync->connector($c)->types(), true)) {
            $linked = CrmLink::query()->where('crm_connection_id', $c->id)->where('local_type', 'deal')->pluck('local_id');
            PipelineDeal::query()->withoutGlobalScopes()->where('agency_id', $c->agency_id)->whereNotIn('id', $linked)->whereNotIn('stage', ['lost', 'settled'])
                ->orderBy('id')->each(fn (PipelineDeal $d) => $this->sync->push($c, 'deal', $d->id));
        }
        $c->forceFill(['status' => 'active', 'progress' => ['done' => (int) ($progress['done'] ?? 0)], 'first_sync_at' => now(), 'undo_until' => now()->addDays(self::UNDO_DAYS)])->save();
        $this->sync->ok($c);
    }

    /**
     * Takes the first sync back: records it added to SoldSolo are removed, and fields it changed are
     * put back. Records SoldSolo added to the CRM stay there (counted, so the agency can remove them).
     *
     * @return array{removed: int, restored: int, left_in_crm: int}
     */
    public function undo(CrmConnection $c, User $by): array
    {
        if ($c->undo_until === null || $c->undo_until->isPast()) {
            throw ValidationException::withMessages(['undo' => 'The first sync can only be undone within '.self::UNDO_DAYS.' days.']);
        }
        $out = ['removed' => 0, 'restored' => 0, 'left_in_crm' => 0];
        DB::transaction(function () use ($c, &$out): void {
            foreach (CrmLink::query()->where('crm_connection_id', $c->id)->where('from_first_sync', true)->get() as $link) {
                if ($link->created_locally_by_sync) {
                    $model = $this->mapper->find($link->local_type, $link->local_id);
                    if ($model instanceof Listing) {
                        if ($model->status === ListingStatus::Draft) {
                            $model->delete();
                            $out['removed']++;
                        }
                    } elseif ($model instanceof Contact || $model instanceof PipelineDeal || $model instanceof PipelineActivity) {
                        $model->delete();
                        $out['removed']++;
                    }
                } elseif ($link->local_type !== 'contact_note') {
                    $out['left_in_crm'] += CrmChange::query()->where('crm_connection_id', $c->id)->where('direction', 'out')->where('local_id', $link->local_id)->where('message', 'like', 'Added to %')->exists() ? 1 : 0;
                }
                $link->delete();
            }
            foreach (CrmChange::query()->where('crm_connection_id', $c->id)->where('direction', 'in')->whereNotNull('local_id')->get() as $change) {
                $before = $change->fields['before'] ?? null;
                if (! is_array($before) || $before === [] || ! ($change->fields['first'] ?? false)) {
                    continue;
                }
                $model = $this->mapper->find($change->record_type, (int) $change->local_id);
                if ($model !== null) {
                    unset($before['opted_out']); // an unsubscribe is never undone
                    $this->mapper->write($c, $change->record_type, $model, $before);
                    $out['restored']++;
                }
            }
        });
        $c->forceFill(['status' => 'paused', 'first_sync_at' => null, 'undo_until' => null, 'cursor' => null, 'preview' => null])->save();
        $this->audit->log('crm.first_sync_undone', $c, [], $out, $by);

        return $out;
    }

    public function pause(CrmConnection $c, bool $paused, User $by): void
    {
        $c->forceFill(['status' => $paused ? 'paused' : ($c->first_sync_at !== null ? 'active' : 'setup')])->save();
        $this->audit->log($paused ? 'crm.paused' : 'crm.resumed', $c, [], [], $by);
    }

    /** Forgets the credentials and stops syncing. Records already synced stay on both sides. */
    public function disconnect(CrmConnection $c, User $by): void
    {
        $c->forceFill(['status' => 'disconnected', 'credentials' => null, 'cursor' => null, 'webhook_secret' => null])->save();
        $this->audit->log('crm.disconnected', $c, [], [], $by);
    }

    /**
     * Compares counts on both sides and lists the differences.
     *
     * @return list<string>
     */
    public function recheck(CrmConnection $c): array
    {
        $label = $this->sync->connector($c)->label();
        $lines = [];
        foreach (['contact' => 'contacts', 'listing' => 'listings'] as $type => $plural) {
            if (! in_array($type, $this->sync->connector($c)->types(), true) || $c->direction($type) === 'off') {
                continue;
            }
            $this->sync->spend($c);
            $remote = $this->sync->connector($c)->count($c, $type);
            $linked = CrmLink::query()->where('crm_connection_id', $c->id)->where('local_type', $type)->count();
            $local = $type === 'contact'
                ? Contact::query()->where('agency_id', $c->agency_id)->whereNull('merged_into_id')->count()
                : Listing::acrossAgencies()->where('agency_id', $c->agency_id)->whereNotIn('status', [ListingStatus::Draft->value, ListingStatus::Archived->value])->count();
            $lines[] = ucfirst($plural).": {$local} in ".Brand::name().", {$remote} in {$label}, {$linked} linked."
                .($remote > $linked ? ' '.($remote - $linked)." in {$label} aren’t linked yet." : '')
                .($local > $linked ? ' '.($local - $linked).' in '.Brand::name().' aren’t linked yet.' : '');
        }
        $c->forceFill(['progress' => array_merge($c->progress ?? [], ['recheck' => ['at' => now()->toIso8601String(), 'lines' => $lines]])])->save();

        return $lines;
    }

    public function retry(CrmChange $change): void
    {
        $c = CrmConnection::query()->findOrFail($change->crm_connection_id);
        $type = (string) ($change->retry['type'] ?? '');
        $id = (int) ($change->retry['id'] ?? 0);
        if ($type === '' || $id === 0) {
            throw ValidationException::withMessages(['change' => 'This change can’t be sent again.']);
        }
        $link = CrmLink::query()->where('crm_connection_id', $c->id)->where('local_type', $type)->where('local_id', $id)->first();
        $link?->forceFill(['local_values' => array_intersect_key($link->local_values ?? [], ['_none' => 1])])->save(); // send every field again
        $change->forceFill(['result' => 'skipped', 'message' => 'Sent again.', 'attempts' => $change->attempts + 1])->save();
        $this->sync->push($c, $type, $id);
    }

    /** "Use the other value": puts the value that lost back on both sides. */
    public function swap(CrmConflict $conflict, User $by): void
    {
        $link = CrmLink::query()->findOrFail($conflict->crm_link_id);
        $c = CrmConnection::query()->findOrFail($conflict->crm_connection_id);
        $value = $conflict->kept === 'remote' ? $conflict->local_value : $conflict->remote_value;
        $model = $this->mapper->find($link->local_type, $link->local_id);
        if ($model === null) {
            throw ValidationException::withMessages(['conflict' => 'That record no longer exists in '.Brand::name().'.']);
        }
        $typed = is_numeric($value) && in_array($conflict->field, ['price_min', 'price_max', 'expected_price', 'bedrooms', 'bathrooms', 'car_spaces'], true) ? (int) $value : $value;
        $this->mapper->write($c, $link->local_type, $model, [$conflict->field => $typed]);
        $conflict->forceFill(['kept' => $conflict->kept === 'remote' ? 'local' : 'remote', 'resolved_by' => $by->id, 'resolved_at' => now()])->save();
        $this->sync->push($c, $link->local_type, $link->local_id);
    }

    public function resolve(CrmReview $review, string $outcome, User $by): void
    {
        $c = CrmConnection::query()->findOrFail($review->crm_connection_id);
        if ($review->kind === 'match') {
            if ($outcome === 'merged' && $review->local_id !== null && ($contact = Contact::query()->find($review->local_id)) !== null) {
                // Linked with blanks on both sides, so the merge fills each from the other and the newest wins a clash.
                $blank = array_fill_keys(CrmMapper::FIELDS['contact'], null);
                CrmLink::query()->create(['crm_connection_id' => $c->id, 'local_type' => 'contact', 'local_id' => $contact->id, 'remote_type' => 'contact', 'remote_id' => (string) $review->remote_id,
                    'local_values' => $blank, 'remote_values' => $blank]);
                $this->sync->apply($c, new CrmRecord('contact', (string) $review->remote_id, $review->remote_values ?? [], now()));
            } elseif ($outcome === 'separate') {
                DB::transaction(function () use ($c, $review): void { // linked before SoldSolo's own change event is handled
                    $model = $this->mapper->write($c, 'contact', null, array_intersect_key($review->remote_values ?? [], array_flip(CrmMapper::FIELDS['contact'])));
                    if ($model !== null) {
                        CrmLink::query()->create(['crm_connection_id' => $c->id, 'local_type' => 'contact', 'local_id' => (int) $model->getKey(), 'remote_type' => 'contact', 'remote_id' => (string) $review->remote_id,
                            'local_values' => $this->mapper->values($c, 'contact', $model), 'remote_values' => $review->remote_values, 'created_locally_by_sync' => true, 'synced_at' => now()]);
                    }
                });
            }
        } elseif ($review->kind === 'deleted') {
            $link = CrmLink::query()->where('crm_connection_id', $c->id)->where('remote_type', $review->record_type)->where('remote_id', (string) $review->remote_id)->first();
            if ($outcome === 'restore' && $review->side === 'remote' && $review->local_id !== null) {
                Contact::withTrashed()->whereKey($review->local_id)->first()?->restore();
            }
            $link?->delete(); // either way the two records are no longer linked
        }
        $review->forceFill(['outcome' => $outcome, 'resolved_by' => $by->id, 'resolved_at' => now()])->save();
        $this->audit->log('crm.review', $review, [], ['outcome' => $outcome], $by);
    }
}
