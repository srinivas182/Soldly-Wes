<?php

namespace App\Domain\Agency\Move;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyInvitation;
use App\Domain\Agency\Move\Notifications\MoveNotice;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Contact\Import\ContactImport;
use App\Domain\Contact\Models\Contact;
use App\Domain\Crm\CrmConnections;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Import\ListingImport;
use App\Domain\Listing\Import\ListingImportItem;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Network\NetworkMembers;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\PortalSelection;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Moving an agency from MRI (or any CRM) to Soldly, in one place (Sprint 34.1).
 *
 * The steps reuse the listing import (REAXML, now with sold history), the contact import (CSV,
 * now with agent, phone, address, tags and first-contact date) and the team invitations. This
 * class keeps the move's own details: where from, when the old system ends, going live together,
 * the switch-over checklist and the old CRM connection.
 */
class AgencyMoves
{
    /** Where agencies move from, with the CRM connector key when Soldly has one. */
    public const SOURCES = [
        'vaultre' => ['label' => 'MRI Vault CRM (VaultRE)', 'crm' => 'vaultre'],
        'eagle' => ['label' => 'MRI Eagle', 'crm' => 'eagle'],
        'mantis' => ['label' => 'MantisProperty', 'crm' => null],
        'rex' => ['label' => 'Rex', 'crm' => 'rex'],
        'agentbox' => ['label' => 'Reapit Sales (Agentbox)', 'crm' => 'agentbox'],
        'other' => ['label' => 'Another system', 'crm' => null],
    ];

    /** The switch-over checklist, in order. */
    public const CHECKLIST = [
        'portals' => 'realestate.com.au, Domain and the other portals now get your listings from {brand}',
        'website' => 'Your website shows listings from {brand} (or links to your {brand} site)',
        'forwarding' => 'Enquiry emails and phone numbers go to the right people',
        'team' => 'Everyone has signed in and knows where things are',
        'final_export' => 'A final export from the old system is saved somewhere safe',
        'cancelled' => 'The old system is cancelled',
    ];

    public function __construct(
        private readonly ListingChecks $checks,
        private readonly ComplianceChecklist $compliance,
        private readonly PortalSelection $portals,
        private readonly CrmConnections $crm,
        private readonly AuditLogger $audit,
    ) {}

    public function for(Agency $agency): ?AgencyMove
    {
        return AgencyMove::query()->where('agency_id', $agency->id)->first();
    }

    /** Start the move, or change where from and when the old system ends. */
    public function save(Agency $agency, string $source, ?string $sourceName, ?string $endsOn, User $by): AgencyMove
    {
        if (! array_key_exists($source, self::SOURCES)) {
            throw ValidationException::withMessages(['source' => 'Choose where you are moving from.']);
        }
        $move = AgencyMove::query()->firstOrNew(['agency_id' => $agency->id]);
        $old = $move->exists ? $move->only(['source', 'source_name', 'old_system_ends_on']) : [];
        $move->fill([
            'source' => $source,
            'source_name' => $source === 'other' ? ($sourceName !== null ? mb_substr(trim($sourceName), 0, 80) : null) : null,
            'old_system_ends_on' => $endsOn !== null && $endsOn !== '' ? Carbon::parse($endsOn)->toDateString() : null,
        ]);
        if (! $move->exists) {
            $move->forceFill(['status' => 'moving', 'started_by' => $by->id, 'checklist' => []]);
        }
        $move->save();
        $this->audit->log($old === [] ? 'move.started' : 'move.updated', $agency, $old, $move->only(['source', 'source_name', 'old_system_ends_on']), $by);

        return $move;
    }

    public function sourceLabel(AgencyMove $move): string
    {
        return $move->source === 'other' && $move->source_name !== null ? $move->source_name : self::SOURCES[$move->source]['label'];
    }

    /** Tick or untick a checklist item. */
    public function tick(AgencyMove $move, string $item, bool $done, User $by): void
    {
        if (! array_key_exists($item, self::CHECKLIST)) {
            throw ValidationException::withMessages(['item' => 'Unknown checklist item.']);
        }
        $list = $move->checklist ?? [];
        if ($done) {
            $list[$item] = now()->toIso8601String();
        } else {
            unset($list[$item]);
        }
        $move->forceFill(['checklist' => $list])->save();
        $this->audit->log('move.checklist', $move->agency, [], ['item' => $item, 'done' => $done], $by);
    }

    /**
     * Where each step stands, for the agency page and the admin list.
     *
     * @return array<string, mixed>
     */
    public function progress(Agency $agency, ?AgencyMove $move): array
    {
        $imports = ListingImport::query()->where('agency_id', $agency->id)->whereIn('status', ['importing', 'done'])->pluck('id');
        $items = ListingImportItem::query()->whereIn('listing_import_id', $imports);
        $listingIds = (clone $items)->where('history', false)->pluck('listing_id')->filter()->unique();
        $statuses = Listing::acrossAgencies()->where('agency_id', $agency->id)->whereIn('id', $listingIds)->toBase()
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $waiting = (int) ($statuses[ListingStatus::Draft->value] ?? 0);
        $live = (int) ($statuses[ListingStatus::Active->value] ?? 0) + (int) ($statuses[ListingStatus::UnderOffer->value] ?? 0);
        $history = Listing::acrossAgencies()->where('agency_id', $agency->id)->where('source', 'import')->whereNull('listed_at')
            ->whereIn('status', [ListingStatus::Sold, ListingStatus::Leased])->count();
        $contactImports = ContactImport::query()->where('agency_id', $agency->id)->where('status', 'done')->count();
        $contacts = Contact::query()->where('agency_id', $agency->id)->whereNull('owner_user_id')->where('source', 'import')->whereNull('merged_into_id')->count();
        $members = $agency->members()->wherePivot('status', 'active')->count();
        $invited = AgencyInvitation::query()->where('agency_id', $agency->id)->whereNull('accepted_at')->where('expires_at', '>', now())->count();
        $crm = $this->connection($agency, $move);
        $checklist = $move->checklist ?? [];

        $steps = [
            'source' => $move !== null,
            'team' => $move !== null && $members > 1 && $invited === 0,
            'listings' => $move !== null && $imports->isNotEmpty(),
            'contacts' => $move !== null && $contactImports > 0,
            'live' => $imports->isNotEmpty() && $waiting === 0 && $move?->went_live_at !== null,
            'switch' => count(array_intersect_key($checklist, self::CHECKLIST)) === count(self::CHECKLIST),
        ];

        return [
            'steps' => $steps,
            'done' => count(array_filter($steps)),
            'total' => count($steps),
            'counts' => ['members' => $members, 'invited' => $invited, 'waiting' => $waiting, 'live' => $live, 'history' => $history, 'contacts' => $contacts, 'contact_imports' => $contactImports],
            'crm' => $crm === null ? null : [
                'id' => $crm->id, 'status' => $crm->status,
                'sending' => collect(array_keys(CrmConnection::DEFAULT_DIRECTIONS))->contains(fn (string $type) => $crm->sendsOut($type)),
            ],
            'days_left' => $move?->old_system_ends_on !== null
                ? (int) Carbon::parse(now('Australia/Sydney')->toDateString())->diffInDays(Carbon::parse($move->old_system_ends_on->toDateString()), false) : null,
        ];
    }

    /** The agency's connection to the CRM it is leaving, if it has one. */
    public function connection(Agency $agency, ?AgencyMove $move): ?CrmConnection
    {
        $crm = $move !== null ? (self::SOURCES[$move->source]['crm'] ?? null) : null;

        return $crm === null ? null : CrmConnection::query()->where('agency_id', $agency->id)->where('crm', $crm)->where('status', '!=', 'disconnected')->latest('id')->first();
    }

    /** "Stop sending to the old CRM": Soldly keeps taking changes in, and writes nothing back. */
    public function stopSending(Agency $agency, AgencyMove $move, User $by): void
    {
        $c = $this->connection($agency, $move) ?? throw ValidationException::withMessages(['crm' => 'There is no connection to '.$this->sourceLabel($move).'.']);
        $this->crm->directions($c, ['contact' => 'from_crm', 'listing' => 'from_crm', 'deal' => 'from_crm', 'note' => 'from_crm', 'task' => 'from_crm', 'activity' => 'off'], $by);
    }

    public function disconnect(Agency $agency, AgencyMove $move, User $by): void
    {
        $c = $this->connection($agency, $move) ?? throw ValidationException::withMessages(['crm' => 'There is no connection to '.$this->sourceLabel($move).'.']);
        $this->crm->disconnect($c, $by);
    }

    /**
     * Imported listings still waiting as drafts.
     *
     * @return Collection<int, Listing>
     */
    public function waiting(Agency $agency): Collection
    {
        $ids = ListingImportItem::query()->where('history', false)
            ->whereIn('listing_import_id', ListingImport::query()->where('agency_id', $agency->id)->whereIn('status', ['importing', 'done'])->select('id'))
            ->pluck('listing_id')->filter();

        return Listing::acrossAgencies()->where('agency_id', $agency->id)->whereIn('id', $ids)->where('status', ListingStatus::Draft)->orderBy('id')->get();
    }

    /**
     * Go live together: every imported draft with the required details and acceptable wording goes
     * live (under offer when it was under offer before). They were already signed with the old
     * system, so no package is needed. Portal unique IDs are kept, so the portals update the existing
     * ads. Advice (photos, price) is reported but doesn't hold a listing back. State documents
     * needed before going live hold it back, unless the principal records that the agency already
     * holds them ($documentsNote, kept on each listing as with approvals). The rest are held with
     * the reason, to fix and try again.
     *
     * @return array{live: int, held: list<array{id: int, address: string, reasons: list<string>}>, advice: list<array{id: int, address: string, notes: list<string>}>}
     */
    public function goLive(Agency $agency, AgencyMove $move, User $by, ?string $documentsNote = null): array
    {
        $before = $this->statusesFromFiles($agency);
        $note = $documentsNote !== null && trim($documentsNote) !== '' ? mb_substr(trim($documentsNote), 0, 500) : null;
        $live = 0;
        $held = [];
        $advice = [];
        foreach ($this->waiting($agency) as $listing) {
            $reasons = [];
            $notes = [];
            foreach ($this->checks->run($listing) as $check) {
                if ($check['passed']) {
                    continue;
                }
                $text = $check['label'].($check['detail'] !== null ? ': '.$check['detail'] : '');
                if (in_array($check['key'], self::HOLDING_CHECKS, true)) {
                    $reasons[] = $text;
                } else {
                    $notes[] = $text;
                }
            }
            $blocking = $this->compliance->blocking($listing, 'live');
            if ($blocking !== [] && $note === null) {
                $reasons[] = ComplianceChecklist::describe($blocking).' If the agency already holds these, say so when you go live.';
            }
            try {
                app(NetworkMembers::class)->assertCanPublish($listing);
            } catch (ValidationException $e) {
                $reasons[] = (string) collect($e->errors())->flatten()->first();
            }
            if ($reasons !== []) {
                $held[] = ['id' => $listing->id, 'address' => $listing->displayAddress(), 'reasons' => $reasons];

                continue;
            }
            DB::transaction(function () use ($listing, $before, $blocking, $note, $by): void {
                if ($blocking !== [] && $note !== null) {
                    $this->compliance->overrideGate($listing, 'live', $by, 'Moved from the old system: '.$note);
                }
                $listing->moveTo(ListingStatus::Active);
                $this->portals->ensure($listing);
                if (($before[(string) $listing->reaxml_unique_id] ?? null) === 'under_offer') {
                    $listing->moveTo(ListingStatus::UnderOffer);
                }
            });
            if ($notes !== []) {
                $advice[] = ['id' => $listing->id, 'address' => $listing->displayAddress(), 'notes' => $notes];
            }
            $live++;
        }
        $report = ['at' => now()->toIso8601String(), 'live' => $live, 'held' => $held, 'advice' => $advice];
        $move->forceFill(['went_live_at' => $live > 0 ? ($move->went_live_at ?? now()) : $move->went_live_at, 'go_live_report' => $report])->save();
        $this->audit->log('move.went_live', $agency, [], ['live' => $live, 'held' => count($held), 'documents_note' => $note], $by);

        return ['live' => $live, 'held' => $held, 'advice' => $advice];
    }

    /** Checks that hold a moved listing back; the others are advice. */
    public const HOLDING_CHECKS = ['details', 'contact', 'wording'];

    public function finish(AgencyMove $move, User $by): void
    {
        $move->forceFill(['status' => 'done', 'finished_at' => now()])->save();
        $this->audit->log('move.finished', $move->agency, [], [], $by);
    }

    /**
     * Daily: three days before the old system ends, with steps still open, the principals and
     * Soldly's team hear about it once. Returns how many agencies were reminded.
     */
    public function remind(): int
    {
        $count = 0;
        $soon = now('Australia/Sydney')->addDays(3)->toDateString(); // dates are Sydney dates
        foreach (AgencyMove::query()->with('agency')->where('status', 'moving')->whereNull('reminded_at')->whereNotNull('old_system_ends_on')
            ->whereDate('old_system_ends_on', '<=', $soon)->get() as $move) {
            $progress = $this->progress($move->agency, $move);
            if ($progress['done'] === $progress['total']) {
                continue;
            }
            $open = array_keys(array_filter($progress['steps'], fn (bool $done) => ! $done));
            $lines = [
                "{$move->agency->name}'s old system (".$this->sourceLabel($move).') ends on '.$move->old_system_ends_on?->format('j F Y').'.',
                'Still to do: '.implode(', ', array_map(fn (string $s) => self::STEP_LABELS[$s], $open)).'.',
            ];
            $notice = new MoveNotice('Your move to '.Brand::name().': '.max(0, (int) $progress['days_left']).' days left', $lines, url('/agency/move'));
            $principals = $move->agency->members()->wherePivot('status', 'active')->wherePivot('role', 'principal')->get();
            Notification::send($principals, $notice);
            Notification::route('mail', (string) config('soldly.contact.support_email'))->notify(new MoveNotice("Move: {$move->agency->name} ends its old system soon", $lines, url('/admin/moves')));
            $move->forceFill(['reminded_at' => now()])->save();
            $count++;
        }

        return $count;
    }

    public const STEP_LABELS = [
        'source' => 'where from',
        'team' => 'the team',
        'listings' => 'listings',
        'contacts' => 'contacts',
        'live' => 'going live',
        'switch' => 'the switch-over checklist',
    ];

    /**
     * The status each listing had in the agency's import files, by unique ID.
     *
     * @return array<string, string>
     */
    private function statusesFromFiles(Agency $agency): array
    {
        $map = [];
        foreach (ListingImport::query()->where('agency_id', $agency->id)->whereIn('status', ['importing', 'done'])->orderBy('id')->get(['id', 'preview']) as $import) {
            foreach ((array) ($import->preview['rows'] ?? []) as $row) {
                if (isset($row['status'], $row['unique_id'])) {
                    $map[(string) $row['unique_id']] = (string) $row['status'];
                }
            }
        }

        return $map;
    }
}
