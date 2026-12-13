<?php

namespace App\Domain\Listing\Import;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Onboarding\TeamInvitations;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Http\SafeUrl;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Switch to SoldSolo: an agency brings its listings, photos and agents from another CRM's REAXML
 * export. A dry run shows what will happen first; listings arrive as drafts (nothing goes to the
 * portals until the agency approves each one); running the same file again updates rather than
 * duplicates; the whole import can be undone for 7 days.
 */
class ListingImports
{
    public const UNDO_DAYS = 7;

    public const DISK = 'local';

    public function __construct(
        private readonly ReaxmlParser $parser,
        private readonly SafeUrl $safeUrl,
        private readonly AuditLogger $audit,
    ) {}

    /** Fetch a REAXML feed from the old CRM's address. */
    public function fetch(string $url): string
    {
        $options = $this->safeUrl->options($url);
        if ($options === null) {
            throw ValidationException::withMessages(['url' => (string) $this->safeUrl->problem($url)]);
        }
        try {
            $response = Http::withOptions($options + ['stream' => false])->timeout(60)->get($url);
        } catch (Throwable) {
            throw ValidationException::withMessages(['url' => 'We could not reach that address.']);
        }
        if (! $response->successful()) {
            throw ValidationException::withMessages(['url' => 'That address answered '.$response->status().'.']);
        }
        if (strlen($response->body()) > ReaxmlParser::MAX_BYTES) {
            throw ValidationException::withMessages(['url' => 'The feed is larger than 20 MB.']);
        }

        return $response->body();
    }

    /** The dry run: nothing changes yet. */
    public function preview(Agency $agency, string $xml, string $sourceName, User $by, bool $withHistory = true): ListingImport
    {
        try {
            $items = $this->parser->parse($xml);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        if ($items === []) {
            throw ValidationException::withMessages(['file' => 'We found no listings in that file.']);
        }

        $members = $this->members($agency);
        $existing = Listing::acrossAgencies()->withTrashed()->where('agency_id', $agency->id)->whereNotNull('reaxml_unique_id')
            ->get(['id', 'reaxml_unique_id', 'status', 'deleted_at', 'source', 'listed_at'])->keyBy('reaxml_unique_id');
        $rows = [];
        $agents = [];
        $seen = [];
        foreach ($items as $item) {
            $current = $existing->get($item['unique_id']);
            [$action, $reason] = match (true) {
                $item['unique_id'] === '' => ['skip', 'No unique ID in the file'],
                isset($seen[$item['unique_id']]) => ['skip', 'Appears twice in the file'],
                $item['attributes']['suburb_name'] === '' || $item['attributes']['state'] === '' => ['skip', 'Address is incomplete'],
                // Sprint 34.1: sold and leased listings come in as history (results, never sent anywhere).
                in_array($item['status'], ['sold', 'leased'], true) && ! $withHistory => ['skip', 'Sold or leased (history not included)'],
                in_array($item['status'], ['sold', 'leased'], true) && $current !== null && $current->deleted_at === null && ! $current->isImportedHistory() => ['skip', 'Already on '.Brand::name()],
                in_array($item['status'], ['sold', 'leased'], true) => ['history', null],
                ! in_array($item['status'], ['current', 'under_offer'], true) => ['skip', 'Not for sale or rent now ('.$item['status'].')'],
                $current !== null && $current->deleted_at === null && $current->status !== ListingStatus::Draft => ['skip', 'Already on '.Brand::name().' and past draft; change it there'],
                $current !== null && $current->deleted_at === null => ['update', null],
                default => ['new', null],
            };
            $seen[$item['unique_id']] = true;
            foreach ($item['agents'] as $agent) {
                $key = $agent['email'] ?? Str::lower($agent['name']);
                $agents[$key] ??= ['key' => $key, 'name' => $agent['name'], 'email' => $agent['email'], 'match' => $agent['email'] !== null ? ($members[$agent['email']] ?? null) : null];
            }
            $rows[] = [
                'unique_id' => $item['unique_id'],
                'status' => $item['status'], // current, under_offer, sold, leased… (Sprint 34.1: go live keeps "under offer")
                'address' => $item['address'],
                'type' => $item['attributes']['listing_type']->value,
                'action' => $action,
                'reason' => $reason,
                'photos' => count($item['photos']),
                'agent' => $item['agents'][0]['name'] ?? null,
            ];
        }

        $path = 'imports/'.$agency->id.'/'.Str::lower((string) Str::ulid()).'.xml';
        Storage::disk(self::DISK)->put($path, $xml);
        $import = ListingImport::query()->create([
            'agency_id' => $agency->id,
            'created_by' => $by->id,
            'source_name' => Str::limit($sourceName, 190, ''),
            'file_path' => $path,
            'preview' => [
                'rows' => $rows,
                'agents' => array_values($agents),
                'counts' => array_merge(['new' => 0, 'update' => 0, 'history' => 0, 'skip' => 0], array_count_values(array_column($rows, 'action'))),
            ],
            'with_history' => $withHistory,
        ]);
        $this->audit->log('listing_import.previewed', $import, [], ['file' => $import->source_name, 'listings' => count($rows)], $by);

        return $import;
    }

    /**
     * Start the import with the agent matching the agency chose (old CRM agent → team member, or none).
     *
     * "invite" (Sprint 34.1) sends a team invitation to an agent with an email who isn't on the team
     * yet; their listings become theirs when they join.
     *
     * @param  array<string, int|string|null>  $agentMap
     * @return list<string> emails that could not be invited, with the reason
     */
    public function start(ListingImport $import, array $agentMap, User $by): array
    {
        if ($import->status !== 'preview') {
            throw ValidationException::withMessages(['import' => 'This import has already run.']);
        }
        $agency = Agency::query()->findOrFail($import->agency_id);
        $members = array_flip($this->members($agency));
        $map = [];
        $problems = [];
        foreach ((array) ($import->preview['agents'] ?? []) as $agent) {
            $chosen = $agentMap[$agent['key']] ?? $agent['match'] ?? null;
            if ($chosen === 'invite' && ($agent['email'] ?? null) !== null) {
                try {
                    app(TeamInvitations::class)->invite($agency, (string) $agent['email'], AgencyRole::Agent, $by);
                } catch (ValidationException $e) {
                    $problems[] = $agent['email'].': '.collect($e->errors())->flatten()->first();
                }
                $map[$agent['key']] = null;

                continue;
            }
            $map[$agent['key']] = $chosen !== null && is_numeric($chosen) && isset($members[(int) $chosen]) ? (int) $chosen : null;
        }
        $import->forceFill(['status' => 'importing', 'agent_map' => $map, 'started_at' => now()])->save();
        $this->audit->log('listing_import.started', $import, [], ['agents' => $map], $by);
        RunListingImport::dispatch($import->id);

        return $problems;
    }

    /**
     * An agent invited from an import has joined: the imported listings that were theirs, still
     * without an agent, become theirs (Sprint 34.1). Returns how many.
     */
    public function assignToNewMember(int $agencyId, User $user): int
    {
        $ids = ListingImportItem::query()->where('agent_key', mb_strtolower((string) $user->email))
            ->whereIn('listing_import_id', ListingImport::query()->where('agency_id', $agencyId)->select('id'))->pluck('listing_id');

        return Listing::acrossAgencies()->where('agency_id', $agencyId)->whereIn('id', $ids)->whereNull('lead_agent_id')->update(['lead_agent_id' => $user->id]);
    }

    /** Called by RunListingImport. Safe to repeat: listings are matched on the CRM's unique ID. */
    public function run(ListingImport $import): void
    {
        $items = $this->parser->parse((string) Storage::disk(self::DISK)->get($import->file_path));
        $actions = [];
        foreach ((array) ($import->preview['rows'] ?? []) as $row) {
            $actions[$row['unique_id']] ??= (string) $row['action']; // the first row with an ID is the one imported
        }
        $map = $import->agent_map ?? [];
        $summary = ['created' => 0, 'updated' => 0, 'history' => 0, 'skipped' => 0, 'photos' => 0];
        $user = User::query()->whereKey($import->created_by)->first();

        foreach ($items as $item) {
            $action = $actions[$item['unique_id']] ?? 'skip';
            $actions[$item['unique_id']] = 'skip'; // later duplicates in the file are skipped
            if ($action === 'skip' || ListingImportItem::query()->where('listing_import_id', $import->id)->where('unique_id', $item['unique_id'])->exists()) {
                $summary['skipped'] += $action === 'skip' ? 1 : 0;

                continue;
            }
            $agentKey = isset($item['agents'][0]) ? ($item['agents'][0]['email'] ?? Str::lower($item['agents'][0]['name'])) : null;
            $attributes = $item['attributes'] + ['lead_agent_id' => $agentKey !== null ? ($map[$agentKey] ?? null) : null];
            $sold = array_intersect_key($attributes, array_flip(['sold_price', 'sold_price_disclosed', 'sold_at']));
            $attributes = array_diff_key($attributes, $sold);

            if ($action === 'history') {
                $record = $this->history($import, $item, $attributes, $sold, $agentKey);
                $summary['history']++;
                if ($user !== null && $record->action === 'created') {
                    $this->copyMedia($record, $item, $user);
                    $summary['photos'] += $record->photos_expected;
                }

                continue;
            }

            $record = DB::transaction(function () use ($import, $item, $attributes, $agentKey): ?ListingImportItem {
                $listing = Listing::acrossAgencies()->withTrashed()->where('agency_id', $import->agency_id)->where('reaxml_unique_id', $item['unique_id'])->lockForUpdate()->first();
                $restored = $listing?->trashed() === true;
                if ($restored) {
                    // Deleted (often by an undo) and imported again; the unique ID stays the agency's. Counts as new.
                    $listing->restore();
                    $listing->forceFill(['status' => ListingStatus::Draft])->save();
                }
                if ($listing !== null && $listing->status !== ListingStatus::Draft) {
                    return null; // published since the dry run: left alone
                }
                $previous = $restored ? null : $listing?->only(array_keys($attributes));
                if ($listing === null) {
                    $listing = new Listing(['agency_id' => $import->agency_id, 'reaxml_unique_id' => $item['unique_id'], 'source' => 'import']);
                }
                $listing->fill($attributes);
                $listing->status = ListingStatus::Draft;
                $listing->save();

                return ListingImportItem::query()->create([
                    'listing_import_id' => $import->id,
                    'listing_id' => $listing->id,
                    'unique_id' => $item['unique_id'],
                    'action' => $previous === null ? 'created' : 'updated',
                    'previous' => $previous !== null ? $this->serialisable($previous) : null,
                    'photos_expected' => count($item['photos']) + count($item['floor_plans']),
                    'agent_key' => $agentKey, // Sprint 18.6: listings follow their agent when they join a network
                ]);
            });
            if ($record === null) {
                $summary['skipped']++;

                continue;
            }
            $summary[$record->action]++;
            if ($user !== null && $record->action === 'created') {
                $this->copyMedia($record, $item, $user);
                $summary['photos'] += $record->photos_expected;
            }
        }

        $import->forceFill(['status' => 'done', 'summary' => $summary, 'finished_at' => now(), 'undo_until' => now()->addDays(self::UNDO_DAYS)])->save();
    }

    /**
     * A sold or leased listing as history (Sprint 34.1): shown with the agency's and agent's
     * results, never live, never sent to the portals or an old CRM, and no alerts or emails.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $sold
     */
    private function history(ListingImport $import, array $item, array $attributes, array $sold, ?string $agentKey): ListingImportItem
    {
        return DB::transaction(function () use ($import, $item, $attributes, $sold, $agentKey): ListingImportItem {
            $listing = Listing::acrossAgencies()->withTrashed()->where('agency_id', $import->agency_id)->where('reaxml_unique_id', $item['unique_id'])->lockForUpdate()->first();
            $restored = $listing?->trashed() === true;
            if ($restored) {
                $listing->restore(); // removed by an undo, imported again: counts as new
            }
            $previous = $listing !== null && ! $restored ? $listing->only([...array_keys($attributes), 'sold_price', 'sold_price_disclosed']) : null;
            $listing ??= new Listing(['agency_id' => $import->agency_id, 'reaxml_unique_id' => $item['unique_id'], 'source' => 'import']);
            $listing->fill($attributes);
            $listing->forceFill([
                'status' => $item['status'] === 'leased' || $attributes['listing_type'] === ListingType::Rental ? ListingStatus::Leased : ListingStatus::Sold,
                'sold_price' => $sold['sold_price'] ?? null,
                'sold_price_disclosed' => (bool) ($sold['sold_price_disclosed'] ?? false),
                'sold_at' => $sold['sold_at'] ?? $listing->sold_at ?? $import->created_at,
            ]);
            $listing->save();

            return ListingImportItem::query()->create([
                'listing_import_id' => $import->id, 'listing_id' => $listing->id, 'unique_id' => $item['unique_id'],
                'action' => $previous === null ? 'created' : 'updated', 'previous' => $previous !== null ? $this->serialisable($previous) : null,
                'photos_expected' => count($item['photos']) + count($item['floor_plans']), 'agent_key' => $agentKey, 'history' => true,
            ]);
        });
    }

    /** @param  array<string, mixed>  $item */
    private function copyMedia(ListingImportItem $record, array $item, User $user): void
    {
        foreach ($item['photos'] as $url) {
            ImportListingMedia::dispatch($record->id, $url, MediaType::Photo->value, $user->id);
        }
        foreach ($item['floor_plans'] as $url) {
            ImportListingMedia::dispatch($record->id, $url, MediaType::FloorPlan->value, $user->id);
        }
    }

    /** Take the import back: new listings still in draft are removed, updated drafts restored. */
    public function undo(ListingImport $import, User $by): int
    {
        if (! $import->canUndo()) {
            throw ValidationException::withMessages(['import' => 'This import can no longer be undone.']);
        }
        $undone = 0;
        foreach ($import->items()->get() as $item) {
            $listing = $item->listing_id !== null ? Listing::acrossAgencies()->whereKey($item->listing_id)->first() : null;
            $removable = $item->history ? $listing?->isImportedHistory() === true : $listing?->status === ListingStatus::Draft;
            if ($listing === null || ! $removable) {
                continue; // approved since: the agency keeps it
            }
            if ($item->action === 'created') {
                $listing->delete();
            } else {
                $listing->forceFill($item->previous ?? [])->save();
            }
            $undone++;
        }
        $import->forceFill(['status' => 'undone'])->save();
        $this->audit->log('listing_import.undone', $import, [], ['listings' => $undone], $by);

        return $undone;
    }

    /**
     * Team members by email, for agent matching.
     *
     * @return array<string, int>
     */
    private function members(Agency $agency): array
    {
        /** @var array<string, int> */
        return $agency->members()->wherePivot('status', 'active')->get(['users.id', 'users.email'])
            ->mapWithKeys(fn (User $u) => [Str::lower($u->email) => $u->id])->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function serialisable(array $attributes): array
    {
        return array_map(fn ($v) => $v instanceof \BackedEnum ? $v->value : ($v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v), $attributes);
    }
}
