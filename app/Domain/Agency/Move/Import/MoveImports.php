<?php

namespace App\Domain\Agency\Move\Import;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Move\AgencyMoves;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Import\ContactImport;
use App\Domain\Contact\Import\ContactImports;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactActivity;
use App\Domain\Contact\Phone;
use App\Domain\Listing\Import\ListingImport;
use App\Domain\Listing\Import\ListingImports;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Bring your data" (Sprint 34.2): an agency drops in whatever its old system exports, and Soldly
 * recognises each file, matches the columns, cleans the data, previews it and brings it in with
 * one press, undoable for 7 days. Contacts go through the contact importer and listings through
 * the REAXML importer, so the 34.1 rules (drafts, silent history, no duplicates) hold.
 *
 * Accuracy is the promise: nothing is guessed silently. Every column is certain (its name and its
 * values agree) or confirmed by the agency; nothing is dropped; every row is accounted for; and
 * once it's in, every record is read back and compared with the file.
 */
class MoveImports
{
    public const MAX_TOTAL_BYTES = 100 * 1024 * 1024;

    public const UNDO_DAYS = 7;

    private const DISK = 'local';

    private const DATE_FIELDS = ['created', 'sold_date', 'date'];

    public function __construct(
        private readonly FileClassifier $classifier,
        private readonly ColumnMatcher $matcher,
        private readonly Cleaner $cleaner,
        private readonly Verifier $verifier,
        private readonly ContactImports $contacts,
        private readonly ListingImports $listings,
        private readonly ListingsToReaxml $reaxml,
        private readonly AuditLogger $audit,
    ) {}

    /** The agency's latest import, if any. */
    public function latest(Agency $agency): ?MoveImport
    {
        return MoveImport::query()->where('agency_id', $agency->id)->whereIn('status', ['preview', 'importing', 'done', 'failed'])->latest('id')->first();
    }

    /**
     * Screen 2: recognise, match, clean and preview everything dropped in.
     *
     * @param  list<UploadedFile>  $uploads
     */
    public function preview(Agency $agency, string $vendor, array $uploads, User $by): MoveImport
    {
        if (! isset(AgencyMoves::SOURCES[$vendor])) {
            throw ValidationException::withMessages(['vendor' => 'Choose the system you are coming from.']);
        }
        if (array_sum(array_map(fn (UploadedFile $f) => (int) $f->getSize(), $uploads)) > self::MAX_TOTAL_BYTES) {
            throw ValidationException::withMessages(['files' => 'Those files add up to more than 100 MB. Add them in two goes.']);
        }
        if (MoveImport::query()->where('agency_id', $agency->id)->where('status', 'importing')->exists()) {
            throw ValidationException::withMessages(['files' => 'An import is still running. Wait for it to finish first.']);
        }
        foreach (MoveImport::query()->where('agency_id', $agency->id)->where('status', 'preview')->get() as $old) {
            $this->discard($old);
        }

        $folder = 'imports/'.$agency->id.'/move-'.Str::lower((string) Str::ulid());
        $files = [];
        foreach ($uploads as $upload) {
            $name = mb_substr(basename((string) $upload->getClientOriginalName()), 0, 120);
            foreach ($this->classifier->classify($name, (string) file_get_contents((string) $upload->getRealPath())) as $source) {
                $files[] = $this->describe($source, $vendor, $folder, count($files));
            }
        }
        if ($files === []) {
            throw ValidationException::withMessages(['files' => 'Add at least one file.']);
        }

        $import = MoveImport::query()->create([
            'agency_id' => $agency->id, 'created_by' => $by->id, 'vendor' => $vendor, 'status' => 'preview', 'files' => $files, 'preview' => [],
        ]);
        $this->plan($import, $agency, $by);
        $this->audit->log('move_import.previewed', $import, [], ['vendor' => $vendor, 'files' => count($files)], $by);

        return $import;
    }

    /**
     * The agency says what columns hold: a field, "keep as written" or "leave out". What it says is
     * confirmed, and teaches the template for its old system.
     *
     * @param  array<string, string|null>  $map
     */
    public function remap(MoveImport $import, int $index, array $map, User $by): void
    {
        $file = $this->previewFile($import, $index);
        $kind = (string) $file['kind'];
        $fields = Fields::for($kind);
        /** @var array<string, string|null> $current */
        $current = (array) $file['map'];
        /** @var array<string, string> $status */
        $status = (array) $file['status'];
        $reasons = (array) ($file['reasons'] ?? []);
        foreach ($map as $header => $field) {
            if (! array_key_exists($header, $current)) {
                continue;
            }
            $field = $field === ColumnMatcher::KEEP && $kind !== 'listings' ? $field : (is_string($field) && isset($fields[$field]) ? $field : null);
            if ($field !== null && $field !== ColumnMatcher::KEEP) {
                foreach ($current as $other => $used) {
                    if ($other !== $header && $used === $field && ! array_key_exists($other, $map)) {
                        throw ValidationException::withMessages(['map' => '"'.(Fields::LABELS[$field] ?? $field).'" is already used for the column "'.$other.'".']);
                    }
                }
            }
            $current[$header] = $field;
            $status[$header] = $status[$header] === 'empty' ? 'empty' : match ($field) {
                null => 'left_out', ColumnMatcher::KEEP => 'kept', default => 'certain',
            };
            unset($reasons[$header]);
        }
        $used = array_filter($current, fn ($f) => $f !== null && $f !== ColumnMatcher::KEEP);
        if (count($used) !== count(array_unique($used))) {
            throw ValidationException::withMessages(['map' => 'Each kind of detail can only come from one column.']);
        }
        $files = $import->files;
        $files[$index] = [...$file, 'map' => $current, 'status' => $status, 'reasons' => $reasons];
        $files[$index]['date_order'] = $this->dateOrder($files[$index]);
        $import->forceFill(['files' => $files])->save();
        $this->matcher->learn($import->vendor, $kind, array_intersect_key($current, $map), true);
        $this->plan($import, Agency::query()->findOrFail($import->agency_id), $by);
    }

    /** "These are right": every match in the file shown for confirming is confirmed as it stands. */
    public function confirm(MoveImport $import, int $index, User $by): void
    {
        $file = $this->previewFile($import, $index);
        if (($file['shape_confirmed'] ?? false) !== true || (($file['addresses_confirmed'] ?? false) !== true && $file['kind'] === 'listings')) {
            $files = $import->files;
            $files[$index]['shape_confirmed'] = true;
            $files[$index]['addresses_confirmed'] = true;
            $import->forceFill(['files' => $files])->save();
            $file = $files[$index];
        }
        $map = [];
        foreach ((array) $file['status'] as $header => $status) {
            if (in_array($status, ['confirm', 'unmatched'], true)) {
                $map[$header] = $file['map'][$header] ?? null;
            }
        }
        if ($map !== []) {
            $this->remap($import, $index, $map, $by);
        } else {
            $this->plan($import, Agency::query()->findOrFail($import->agency_id), $by);
        }
    }

    /** "This file is…": contacts, listings, notes, or leave it out. */
    public function setKind(MoveImport $import, int $index, string $kind, User $by): void
    {
        $file = $this->previewFile($import, $index);
        $allowed = $file['kind'] === 'unreadable' || $file['format'] === 'reaxml' ? ['skip'] : [...Fields::KINDS, 'skip'];
        if (! in_array($kind, $allowed, true)) {
            throw ValidationException::withMessages(['kind' => 'That file can\'t be used that way.']);
        }
        $files = $import->files;
        if ($kind === 'skip') {
            $files[$index]['kind'] = 'skip';
        } else {
            [$headers, $rows] = Csv::read((string) Storage::disk(self::DISK)->get((string) $file['path']));
            $match = $this->matcher->match($import->vendor, $kind, $headers, $rows);
            $files[$index] = [...$file, 'kind' => $kind, ...$match];
            $files[$index]['date_order'] = $this->dateOrder($files[$index]);
        }
        $import->forceFill(['files' => $files])->save();
        $this->plan($import, Agency::query()->findOrFail($import->agency_id), $by);
    }

    /** The agency's answer when a file's dates could be read either way. */
    public function setDateOrder(MoveImport $import, int $index, string $order, User $by): void
    {
        $this->previewFile($import, $index);
        if (! in_array($order, ['dmy', 'mdy'], true)) {
            throw ValidationException::withMessages(['order' => 'Choose how the dates are written.']);
        }
        $files = $import->files;
        $files[$index]['date_order'] = $order;
        $files[$index]['date_order_set'] = true;
        $import->forceFill(['files' => $files])->save();
        $this->plan($import, Agency::query()->findOrFail($import->agency_id), $by);
    }

    /** Who looks after an old agent's listings now: a team member, an invitation, or nobody yet. */
    public function setAgent(MoveImport $import, string $key, string $choice): void
    {
        if ($import->status !== 'preview' || ! in_array($key, array_column((array) ($import->preview['agents'] ?? []), 'key'), true)) {
            throw ValidationException::withMessages(['agent' => 'That agent is no longer in the preview.']);
        }
        $agency = Agency::query()->findOrFail($import->agency_id);
        if (! in_array($choice, ['invite', 'none'], true) && ! $agency->members()->wherePivot('status', 'active')->whereKey((int) $choice)->exists()) {
            throw ValidationException::withMessages(['agent' => 'Choose someone on your team.']);
        }
        $preview = $import->preview;
        $preview['agent_map'] = [...(array) ($preview['agent_map'] ?? []), $key => $choice];
        $preview['check'] = array_values(array_filter((array) $preview['check'], fn ($c) => ! (($c['type'] ?? '') === 'agent' && ($c['key'] ?? '') === $key)));
        $preview['ready'] = $this->ready($import->files, $preview);
        $import->forceFill(['preview' => $preview])->save();
    }

    /** Screen 3: one press brings it all in, in the background. */
    public function start(MoveImport $import, User $by): void
    {
        if ($import->status !== 'preview') {
            throw ValidationException::withMessages(['import' => 'This import has already run.']);
        }
        if (($import->preview['ready'] ?? false) !== true) {
            throw ValidationException::withMessages(['import' => 'A few things above need your answer first.']);
        }
        $import->forceFill(['status' => 'importing', 'progress' => 1])->save();
        $this->audit->log('move_import.started', $import, [], [], $by);
        RunMoveImport::dispatch($import->id);
    }

    /** The background work: contacts, then notes (which attach to them), then listings. */
    public function run(MoveImport $import): void
    {
        $by = User::query()->find($import->created_by);
        $agency = Agency::query()->find($import->agency_id);
        if ($by === null || $agency === null) {
            $import->forceFill(['status' => 'failed'])->save();

            return;
        }
        try {
            $summary = ['contacts_created' => 0, 'contacts_updated' => 0, 'consents' => 0, 'notes' => 0, 'invite_problems' => []];
            $ids = $import->contact_import_ids ?? [];
            foreach ($ids as $i => $id) {
                $contactImport = ContactImport::query()->find($id);
                if ($contactImport !== null && $contactImport->status === 'preview') {
                    $this->contacts->run($contactImport, $by);
                    $contactImport->refresh();
                    $summary['contacts_created'] += (int) ($contactImport->summary['created'] ?? 0);
                    $summary['contacts_updated'] += (int) ($contactImport->summary['updated'] ?? 0);
                    $summary['consents'] += (int) ($contactImport->summary['consents'] ?? 0);
                }
                $import->forceFill(['progress' => 5 + (int) (55 * ($i + 1) / max(1, count($ids)))])->save();
            }
            $summary['notes'] = $this->importNotes($import, $agency);
            $import->forceFill(['progress' => 80])->save();

            $listingImport = $import->listing_import_id !== null ? ListingImport::query()->find($import->listing_import_id) : null;
            if ($listingImport !== null && $listingImport->status === 'preview') {
                $map = [];
                foreach ((array) ($import->preview['agent_map'] ?? []) as $key => $choice) {
                    $map[(string) $key] = $choice === 'none' ? null : ($choice === 'invite' ? 'invite' : (int) $choice);
                }
                $summary['invite_problems'] = $this->listings->start($listingImport, $map, $by);
                $listingImport->refresh();
            }
            // History links to listings, so it comes in once they are in (now, or when the listings job ends).
            if ($listingImport === null || ! in_array($listingImport->status, ['preview', 'importing'], true)) {
                $summary['history'] = $this->importHistory($import, $agency);
            } else {
                $summary['history_pending'] = true;
            }
            foreach ($import->files as $file) {
                if (in_array($file['kind'], Fields::KINDS, true) && is_array($file['map'] ?? null)) {
                    $this->matcher->learn($import->vendor, (string) $file['kind'], $file['map'], false);
                }
            }
            $import->forceFill(['status' => 'done', 'progress' => 100, 'summary' => $summary, 'undo_until' => now()->addDays(self::UNDO_DAYS)])->save();
            $this->audit->log('move_import.done', $import, [], $summary, $by);
            VerifyMoveImport::dispatch($import->id);
        } catch (\Throwable $e) {
            Log::error('Move import '.$import->id.' failed: '.$e->getMessage());
            $this->takeBackOut($import, $by); // all or nothing: a half-finished import is taken back out
            $import->forceFill(['status' => 'failed'])->save();
        }
    }

    /**
     * Read every record back and compare it with the files. False while listings are still coming in.
     */
    public function verify(MoveImport $import): bool
    {
        $listings = $this->verifier->listings($import);
        if ($listings === null) {
            return false;
        }
        $summary = $import->summary ?? [];
        if (($summary['history_pending'] ?? false) === true) {
            $agency = Agency::query()->findOrFail($import->agency_id);
            $summary['history'] = $this->importHistory($import, $agency);
            unset($summary['history_pending']);
            $import->forceFill(['summary' => $summary])->save();
        }
        $summary['verified'] = [
            'contacts' => $this->verifier->contacts($import),
            'listings' => $listings,
            'notes' => $this->verifier->notes($import),
            'at' => now()->toIso8601String(),
        ];
        $import->forceFill(['summary' => $summary])->save();

        return true;
    }

    /** Take the whole import back out, within 7 days. Anything the agency has changed since is kept. */
    public function undo(MoveImport $import, User $by): void
    {
        if (! $import->canUndo()) {
            throw ValidationException::withMessages(['import' => 'This import can no longer be undone.']);
        }
        $listingImport = $import->listing_import_id !== null ? ListingImport::query()->find($import->listing_import_id) : null;
        if ($listingImport !== null && $listingImport->status === 'importing') {
            throw ValidationException::withMessages(['import' => 'The listings are still coming in. Undo once they have finished.']);
        }
        $this->takeBackOut($import, $by);
        $import->forceFill(['status' => 'undone'])->save();
        $this->audit->log('move_import.undone', $import, [], [], $by);
    }

    private function takeBackOut(MoveImport $import, User $by): void
    {
        $listingImport = $import->listing_import_id !== null ? ListingImport::query()->find($import->listing_import_id) : null;
        if ($listingImport !== null && $listingImport->canUndo()) {
            $this->listings->undo($listingImport, $by);
        }
        ContactActivity::query()->where('move_import_id', $import->id)->delete();
        foreach (ContactImport::query()->whereIn('id', $import->contact_import_ids ?? [])->get() as $contactImport) {
            if ($contactImport->canUndo()) {
                $this->contacts->undo($contactImport, $by);
            }
        }
    }

    /** Start again: the preview goes. */
    public function discard(MoveImport $import): void
    {
        if ($import->status === 'preview') {
            $this->dropSubImports($import);
            $import->forceFill(['status' => 'discarded'])->save();
        }
    }

    /**
     * What the progress screen shows, read live (listings finish in their own background job).
     *
     * @return array<string, mixed>
     */
    public function status(MoveImport $import): array
    {
        $listingImport = $import->listing_import_id !== null ? ListingImport::query()->find($import->listing_import_id) : null;

        return [
            'status' => $import->status,
            'progress' => $import->progress,
            'summary' => $import->summary,
            'listings' => $listingImport === null ? null : ['status' => $listingImport->status, 'summary' => $listingImport->summary],
            'can_undo' => $import->canUndo(),
            'undo_until' => $import->undo_until?->toIso8601String(),
        ];
    }

    /** Every row that won't come in, with the reason: the "left out" download. */
    public function leftOut(MoveImport $import): string
    {
        $agency = Agency::query()->findOrFail($import->agency_id);
        $rows = [];
        foreach ($import->files as $index => $file) {
            if ($file['kind'] === 'unreadable' || $file['kind'] === 'skip' || $file['kind'] === 'unknown') {
                $rows[] = [$file['name'], '', 'Whole file', $file['problem'] ?? 'You chose to leave this file out'];
            }
        }
        foreach ($import->files as $file) {
            if (in_array($file['kind'], Fields::KINDS, true) && $file['path'] !== null && $file['format'] !== 'reaxml') {
                [$headers, $data] = Csv::read((string) Storage::disk(self::DISK)->get((string) $file['path']));
                foreach (Csv::misshapen($headers, $data) as $row) {
                    $rows[] = [$file['name'], (string) $row, 'Whole row', 'Its values don\'t line up with the columns'];
                }
            }
        }
        foreach ((array) ($import->preview['contacts']['left_out'] ?? []) as $row) {
            $rows[] = [(string) $row['file'], (string) $row['row'], (string) $row['who'], 'No email or mobile, so it can\'t be a contact'];
        }
        $listingImport = $import->listing_import_id !== null ? ListingImport::query()->find($import->listing_import_id) : null;
        foreach ((array) ($import->preview['listings']['unreadable'] ?? []) as $row) {
            $rows[] = [(string) $row['file'], (string) $row['row'], (string) $row['address'], 'We couldn\'t read this address'];
        }
        foreach ((array) ($listingImport?->preview['rows'] ?? []) as $row) {
            if (($row['action'] ?? '') === 'skip') {
                $rows[] = ['Listings', '', (string) $row['address'], (string) $row['reason']];
            }
        }
        foreach ($this->records($import, $agency, ['notes', ...Fields::HISTORY])['unmatched'] as $note) {
            $rows[] = [$note['file'], (string) $note['row'], $note['who'], $note['why']];
        }

        return Csv::write(['File', 'Row', 'Record', 'Why it was left out'], $rows);
    }

    /**
     * @param  array{name: string, kind: string, format: string, data: string, problem: string|null}  $source
     * @return array<string, mixed>
     */
    private function describe(array $source, string $vendor, string $folder, int $index): array
    {
        $file = ['name' => $source['name'], 'kind' => $source['kind'], 'format' => $source['format'], 'problem' => $source['problem'], 'path' => null, 'rows' => 0,
            'map' => null, 'status' => [], 'reasons' => [], 'columns' => [], 'date_order' => 'none', 'date_order_set' => false];
        if ($source['problem'] !== null) {
            return $file;
        }
        $file['path'] = $folder.'/'.$index.($source['format'] === 'reaxml' ? '.xml' : '.csv');
        Storage::disk(self::DISK)->put($file['path'], $source['data']);
        if ($source['format'] === 'reaxml') {
            $file['rows'] = substr_count($source['data'], '<uniqueID');

            return $file;
        }
        [$headers, $rows] = Csv::read($source['data']);
        $file['rows'] = count($rows);
        $file['columns'] = array_map(function (int $i, string $header) use ($rows): array {
            $values = array_slice(ColumnMatcher::values($rows, $i), 0, 200);

            return ['header' => $header, 'hint' => Values::hint($values), 'samples' => array_map(fn ($v) => mb_substr($v, 0, 60), array_slice(array_values(array_unique($values)), 0, 3))];
        }, array_keys($headers), $headers);
        if (in_array($source['kind'], Fields::KINDS, true)) {
            $file = [...$file, ...$this->matcher->match($vendor, $source['kind'], $headers, $rows)];
            $file['date_order'] = $this->dateOrder($file, $headers, $rows);
        }

        return $file;
    }

    /**
     * How a file writes dates like 3/2/2026, from every date column in it (null: we must ask).
     *
     * @param  array<string, mixed>  $file
     * @param  list<string>|null  $headers
     * @param  list<list<string>>|null  $rows
     */
    private function dateOrder(array $file, ?array $headers = null, ?array $rows = null): ?string
    {
        if (($file['date_order_set'] ?? false) === true) {
            return $file['date_order'];
        }
        if ($headers === null || $rows === null) {
            if ($file['path'] === null) {
                return 'none';
            }
            [$headers, $rows] = Csv::read((string) Storage::disk(self::DISK)->get((string) $file['path']));
        }
        $values = [];
        foreach ($headers as $i => $header) {
            if (in_array($file['map'][$header] ?? null, self::DATE_FIELDS, true)) {
                array_push($values, ...ColumnMatcher::values($rows, $i));
            }
        }

        return Values::dateOrder($values);
    }

    /** Work out the whole preview again from the files as they are now. */
    private function plan(MoveImport $import, Agency $agency, User $by): void
    {
        $this->dropSubImports($import);
        $from = AgencyMoves::SOURCES[$import->vendor]['label'];
        $check = [];
        $contactIds = [];
        $contacts = ['rows' => 0, 'new' => 0, 'merge' => 0, 'skip' => 0, 'marketing' => 0, 'sample' => [], 'changes' => [], 'left_out' => []];
        $sheets = [];
        $reaxml = [];
        $unreadable = [];

        foreach ($import->files as $index => $file) {
            if ($file['kind'] === 'skip') {
                continue;
            }
            if ($file['problem'] !== null) {
                $check[] = ['type' => 'file', 'file' => $index, 'message' => $file['name'].': '.$file['problem']];

                continue;
            }
            if ($file['kind'] === 'unknown') {
                $check[] = ['type' => 'kind', 'file' => $index, 'message' => 'What is in '.$file['name'].'?'];

                continue;
            }
            $pending = $this->pending($file);
            if ($pending !== []) {
                $check[] = ['type' => 'confirm', 'file' => $index, 'message' => 'Please confirm '.count($pending).' '.Str::plural('column', count($pending)).' in '.$file['name'].'.'];
            }
            if ($file['date_order'] === null) {
                $check[] = ['type' => 'dates', 'file' => $index, 'message' => 'Dates in '.$file['name'].' could be read two ways. How are they written?'];
            }
            $data = (string) Storage::disk(self::DISK)->get((string) $file['path']);
            if ($file['format'] === 'reaxml') {
                $reaxml[] = $data;

                continue;
            }
            [$headers, $rows] = $this->rows($file, $data);
            $misshapen = Csv::misshapen($headers, Csv::read($data)[1]);
            if ($misshapen !== [] && ($file['shape_confirmed'] ?? false) !== true) {
                $check[] = ['type' => 'shape', 'file' => $index, 'message' => count($misshapen).' '.Str::plural('row', count($misshapen)).' in '.$file['name'].' don\'t line up with the columns (often a stray comma): row '.implode(', ', array_slice($misshapen, 0, 10)).(count($misshapen) > 10 ? '…' : '').'. Fix them in your file and add it again, or leave those rows out.'];
            }
            /** @var array<string, string|null> $map */
            $map = (array) $file['map'];
            $order = in_array($file['date_order'], ['dmy', 'mdy'], true) ? (string) $file['date_order'] : 'dmy';
            if ($file['kind'] === 'contacts') {
                if (! in_array('email', $map, true) && ! in_array('mobile', $map, true)) {
                    $check[] = ['type' => 'columns', 'file' => $index, 'message' => 'Which column in '.$file['name'].' holds the email or mobile?'];

                    continue;
                }
                $clean = $this->cleaner->contacts($headers, $rows, $map, $order, $from);
                try {
                    $contactImport = $this->contacts->preview($agency, $clean['csv'], $file['name'], $by);
                } catch (ValidationException $e) {
                    $check[] = ['type' => 'columns', 'file' => $index, 'message' => $file['name'].': '.collect($e->errors())->flatten()->first()];

                    continue;
                }
                $contactIds[] = $contactImport->id;
                foreach (['new', 'merge', 'skip', 'marketing'] as $key) {
                    $contacts[$key] += (int) ($contactImport->preview['counts'][$key] ?? 0);
                }
                $contacts['rows'] += count($rows);
                foreach ((array) ($contactImport->preview['rows'] ?? []) as $row) {
                    if (count($contacts['sample']) < 8 && ($row['action'] ?? '') !== 'skip') {
                        $contacts['sample'][] = ['name' => $row['name'], 'email' => $row['email'], 'mobile' => $row['mobile'], 'action' => $row['action']];
                    }
                }
                foreach ($clean['left_out'] as $row) {
                    if (count($contacts['left_out']) < 5000) {
                        $contacts['left_out'][] = ['file' => $file['name'], ...$row];
                    }
                }
                foreach ($clean['changes'] as $change) {
                    if (count($contacts['changes']) < Cleaner::MAX_LISTED) {
                        $contacts['changes'][] = ['file' => $file['name'], ...$change];
                    }
                }
            } elseif ($file['kind'] === 'listings') {
                if (! in_array('suburb', $map, true) && ! in_array('address', $map, true)) {
                    $check[] = ['type' => 'columns', 'file' => $index, 'message' => 'Which column in '.$file['name'].' holds the address or suburb?'];

                    continue;
                }
                $cleanRows = $this->cleaner->listings($headers, $rows, $map, $order);
                $review = $this->reaxml->review($headers, $cleanRows, $map);
                if ($review['unsure'] !== [] && ($file['addresses_confirmed'] ?? false) !== true) {
                    $check[] = ['type' => 'addresses', 'file' => $index, 'message' => 'Please check how we read '.count($review['unsure']).' '.Str::plural('address', count($review['unsure'])).' in '.$file['name'].'.',
                        'rows' => array_slice($review['unsure'], 0, 50)];
                }
                foreach ($review['unreadable'] as $row) {
                    $unreadable[] = ['file' => $file['name'], ...$row];
                }
                $sheets[] = ['headers' => $headers, 'rows' => $cleanRows, 'map' => $map];
            } elseif ($file['kind'] === 'notes' && ! in_array('note', $map, true)) {
                $check[] = ['type' => 'columns', 'file' => $index, 'message' => 'Which column in '.$file['name'].' holds the note?'];
            } elseif (in_array($file['kind'], Fields::HISTORY, true)) {
                $missing = array_filter([
                    in_array('address', $map, true) ? null : 'the home',
                    in_array('date', $map, true) ? null : 'the date',
                    array_intersect(['email', 'mobile', 'name', 'first_name'], $map) !== [] ? null : 'the person',
                ]);
                if ($missing !== []) {
                    $check[] = ['type' => 'columns', 'file' => $index, 'message' => 'Which columns in '.$file['name'].' hold '.implode(' and ', $missing).'?'];
                }
            }
        }

        // People at open homes or who enquired, not in the contacts: new contacts, with no marketing consent (Sprint 34.3).
        $import->forceFill(['contact_import_ids' => $contactIds])->save();
        $people = $this->newPeople($import, $agency);
        $newPeople = 0;
        if ($people !== []) {
            try {
                $peopleImport = $this->contacts->preview($agency, Csv::write(['name', 'email', 'mobile'], $people), 'People from open homes and enquiries', $by);
                $contactIds[] = $peopleImport->id;
                $newPeople = (int) ($peopleImport->preview['counts']['new'] ?? 0);
                $import->forceFill(['contact_import_ids' => $contactIds])->save();
            } catch (ValidationException) {
                // nobody with an email or mobile: their rows are listed as left out
            }
        }

        $listings = null;
        $agents = [];
        $listingImportId = null;
        if ($sheets !== [] || $reaxml !== []) {
            try {
                $listingImport = $this->listings->preview($agency, $this->reaxml->document($sheets, $reaxml), 'Listings from '.$from, $by, true);
                $listingImportId = $listingImport->id;
                $rows = (array) ($listingImport->preview['rows'] ?? []);
                $by_action = fn (string $action) => array_values(array_filter($rows, fn ($r) => ($r['action'] ?? '') === $action));
                $listings = [
                    'rows' => count($rows) + count($unreadable),
                    'current' => count($by_action('new')) + count($by_action('update')),
                    'history' => count($by_action('history')),
                    'skip' => count($by_action('skip')) + count($unreadable),
                    'sample' => array_slice(array_map(fn ($r) => ['address' => $r['address'], 'status' => $r['status'], 'action' => $r['action']], [...$by_action('new'), ...$by_action('update'), ...$by_action('history')]), 0, 8),
                    'skipped' => array_slice([...array_map(fn ($r) => ['address' => $r['address'], 'reason' => 'We couldn\'t read this address'], $unreadable),
                        ...array_map(fn ($r) => ['address' => $r['address'], 'reason' => $r['reason']], $by_action('skip'))], 0, 20),
                    'unreadable' => array_slice($unreadable, 0, 5000),
                ];
                $decided = (array) ($import->preview['agent_map'] ?? []);
                foreach ((array) ($listingImport->preview['agents'] ?? []) as $agent) {
                    $agents[] = $agent;
                    if (($agent['match'] ?? null) === null && ! array_key_exists($agent['key'], $decided)) {
                        $check[] = ['type' => 'agent', 'key' => $agent['key'], 'message' => 'Who looks after '.$agent['name'].'\'s listings now?'];
                    }
                }
            } catch (ValidationException $e) {
                $check[] = ['type' => 'listings', 'message' => (string) collect($e->errors())->flatten()->first()];
            }
        }

        $import->forceFill(['contact_import_ids' => $contactIds, 'listing_import_id' => $listingImportId])->save();
        $notes = $this->records($import, $agency, ['notes']);
        $homes = $this->homes($import, $agency);
        $history = [];
        foreach (Fields::HISTORY as $kind) {
            $r = $this->records($import, $agency, [$kind], false, $homes);
            if ($r['total'] > 0) {
                $history[$kind] = ['rows' => $r['total'], 'matched' => count($r['matched']), 'unmatched' => count($r['unmatched']), 'linked' => $r['linked'],
                    'sample' => array_slice($r['matched'], 0, 5), 'unmatched_sample' => array_slice($r['unmatched'], 0, 10)];
            }
        }
        $preview = [
            'history' => $history === [] ? null : [...$history, 'new_people' => $newPeople],
            'contacts' => $contacts['rows'] > 0 ? $contacts : null,
            'listings' => $listings,
            'notes' => $notes['total'] > 0 ? ['rows' => $notes['total'], 'matched' => count($notes['matched']), 'unmatched' => count($notes['unmatched']),
                'sample' => array_slice($notes['matched'], 0, 5), 'unmatched_sample' => array_slice($notes['unmatched'], 0, 10)] : null,
            'agents' => $agents,
            'agent_map' => (array) ($import->preview['agent_map'] ?? []),
            'check' => $check,
        ];
        $preview['ready'] = $this->ready($import->files, $preview);
        $import->forceFill(['preview' => $preview])->save();
    }

    /**
     * Ready only when every file is usable or left out, every match is certain or confirmed, and
     * every question is answered.
     *
     * @param  list<array<string, mixed>>  $files
     * @param  array<string, mixed>  $preview
     */
    private function ready(array $files, array $preview): bool
    {
        $something = ($preview['contacts'] ?? null) !== null || ($preview['listings'] ?? null) !== null || ($preview['notes'] ?? null) !== null || ($preview['history'] ?? null) !== null;

        return $something && (array) ($preview['check'] ?? []) === [];
    }

    /**
     * Columns still waiting for the agency's word.
     *
     * @param  array<string, mixed>  $file
     * @return list<string>
     */
    private function pending(array $file): array
    {
        return array_keys(array_filter((array) ($file['status'] ?? []), fn ($s) => in_array($s, ['confirm', 'unmatched'], true)));
    }

    /**
     * Notes, open homes and enquiries, each matched to exactly one contact (by email, mobile, or a
     * name only one person has), or listed as unmatched with the reason; never attached to a guess.
     * People in open-home and enquiry files with an email or mobile become contacts if they aren't
     * already (Sprint 34.3).
     *
     * @param  list<string>  $kinds
     * @return array{total: int, linked: int, matched: list<array{who: string, date: string|null, note: string}>, unmatched: list<array{file: string, row: int, who: string, why: string}>, rows: list<array{contact: Contact|null, note: array<string, mixed>, listing_id: int|null}>}
     */
    private function records(MoveImport $import, Agency $agency, array $kinds, bool $resolve = false, ?HomeMatcher $homes = null): array
    {
        $out = ['total' => 0, 'linked' => 0, 'matched' => [], 'unmatched' => [], 'rows' => []];
        [$emails, $mobiles, $names] = $this->incomingContacts($import);
        foreach ($import->files as $file) {
            $kind = (string) $file['kind'];
            if (! in_array($kind, $kinds, true) || $file['problem'] !== null || ! $this->usable($file)) {
                continue;
            }
            [$headers, $rows] = $this->rows($file);
            $order = in_array($file['date_order'], ['dmy', 'mdy'], true) ? (string) $file['date_order'] : 'dmy';
            foreach ($rows as $r => $row) {
                $note = $kind === 'notes' ? $this->cleaner->noteRow($headers, $row, (array) $file['map'], $order) + ['address' => null]
                    : $this->cleaner->historyRow($kind, $headers, $row, (array) $file['map'], $order);
                $who = $note['name'] ?? $note['email'] ?? (string) Phone::display($note['mobile']);
                if ($note['note'] === null) {
                    if ($kind !== 'notes') {
                        $out['total']++;
                        $out['unmatched'][] = ['file' => $file['name'], 'row' => $r + 2, 'who' => $who !== '' ? $who : '(no name)', 'why' => $note['address'] === null ? 'No home given' : 'No date we can read'];
                    }

                    continue;
                }
                $out['total']++;
                $person = $kind !== 'notes' && ($note['email'] !== null || $note['mobile'] !== null);
                $contact = $resolve ? $this->findContact($agency, $note) : null;
                $found = $resolve ? $contact !== null : ($person || $this->wouldMatch($agency, $note, $emails, $mobiles, $names));
                if (! $found) {
                    $out['unmatched'][] = ['file' => $file['name'], 'row' => $r + 2, 'who' => $who !== '' ? $who : '(no name)', 'why' => 'No contact matches exactly'];

                    continue;
                }
                $listingId = $homes?->find($note['address']);
                $out['linked'] += $listingId !== null ? 1 : 0;
                $out['matched'][] = ['who' => $who, 'date' => $note['date']?->toDateString(), 'note' => Str::limit($note['note'], 120)];
                if ($resolve) {
                    $out['rows'][] = ['contact' => $contact, 'note' => $note, 'listing_id' => $listingId !== null && $listingId > 0 ? $listingId : null];
                }
            }
        }

        return $out;
    }

    /**
     * Whether a notes or history file has the columns it needs.
     *
     * @param  array<string, mixed>  $file
     */
    private function usable(array $file): bool
    {
        $map = (array) ($file['map'] ?? []);

        return match ($file['kind']) {
            'notes' => in_array('note', $map, true),
            'open_homes', 'enquiries' => in_array('address', $map, true) && in_array('date', $map, true) && array_intersect(['email', 'mobile', 'name', 'first_name'], $map) !== [],
            default => false,
        };
    }

    /**
     * People in open-home and enquiry files with an email or mobile who aren't contacts yet and
     * aren't in the contacts files, once each.
     *
     * @return list<list<string>>
     */
    private function newPeople(MoveImport $import, Agency $agency): array
    {
        [$emails, $mobiles] = $this->incomingContacts($import);
        $people = [];
        foreach ($import->files as $file) {
            if (! in_array($file['kind'], Fields::HISTORY, true) || $file['problem'] !== null || ! $this->usable($file)) {
                continue;
            }
            [$headers, $rows] = $this->rows($file);
            foreach ($rows as $row) {
                $p = $this->cleaner->historyRow((string) $file['kind'], $headers, $row, (array) $file['map'], 'dmy');
                if ($p['email'] === null && $p['mobile'] === null) {
                    continue;
                }
                $key = $p['email'] ?? (string) $p['mobile'];
                if (isset($people[$key]) || ($p['email'] !== null && isset($emails[$p['email']])) || ($p['mobile'] !== null && isset($mobiles[$p['mobile']]))
                    || $this->findContact($agency, $p) !== null) {
                    continue;
                }
                $people[$key] = [(string) $p['name'], (string) $p['email'], (string) $p['mobile']];
            }
        }

        return array_values($people);
    }

    /** The agency's listings, and the ones this import will bring in, by address. */
    private function homes(MoveImport $import, Agency $agency): HomeMatcher
    {
        $homes = new HomeMatcher($agency->id);
        $listingImport = $import->listing_import_id !== null ? ListingImport::query()->find($import->listing_import_id) : null;
        foreach ((array) ($listingImport?->preview['rows'] ?? []) as $row) {
            if (in_array($row['action'] ?? '', ['new', 'history'], true)) {
                $homes->expect((string) $row['address']);
            }
        }

        return $homes;
    }

    /**
     * Emails, mobiles and names (with how many people have each) in the contacts files being imported.
     *
     * @return array{0: array<string, true>, 1: array<string, true>, 2: array<string, int>}
     */
    private function incomingContacts(MoveImport $import): array
    {
        $emails = $mobiles = $names = [];
        foreach (ContactImport::query()->whereIn('id', $import->contact_import_ids ?? [])->get() as $contactImport) {
            [$headers, $rows] = Csv::read((string) Storage::disk(self::DISK)->get($contactImport->file_path));
            $at = array_flip($headers);
            foreach ($rows as $row) {
                $email = isset($at['email']) ? mb_strtolower(trim((string) ($row[$at['email']] ?? ''))) : '';
                $mobile = isset($at['mobile']) ? Phone::normalise((string) ($row[$at['mobile']] ?? '')) : null;
                if ($email === '' && $mobile === null) {
                    continue;
                }
                $name = isset($at['name']) && ($row[$at['name']] ?? '') !== '' ? (string) $row[$at['name']]
                    : trim((isset($at['first name']) ? (string) ($row[$at['first name']] ?? '') : '').' '.(isset($at['last name']) ? (string) ($row[$at['last name']] ?? '') : ''));
                if ($email !== '') {
                    $emails[$email] = true;
                }
                if ($mobile !== null) {
                    $mobiles[$mobile] = true;
                }
                if ($name !== '') {
                    $names[mb_strtolower($name)] = ($names[mb_strtolower($name)] ?? 0) + 1;
                }
            }
        }

        return [$emails, $mobiles, $names];
    }

    /**
     * @param  array{email: string|null, mobile: string|null, name: string|null}  $note
     * @param  array<string, true>  $emails
     * @param  array<string, true>  $mobiles
     * @param  array<string, int>  $names
     */
    private function wouldMatch(Agency $agency, array $note, array $emails, array $mobiles, array $names): bool
    {
        if ($note['email'] !== null && isset($emails[$note['email']])) {
            return true;
        }
        if ($note['mobile'] !== null && isset($mobiles[$note['mobile']])) {
            return true;
        }
        if ($note['email'] === null && $note['mobile'] === null && $note['name'] !== null) {
            $owned = ['agency_id' => $agency->id, 'owner_user_id' => null];
            $inSoldly = Contacts::owned($owned)->whereRaw('lower(name) = ?', [mb_strtolower($note['name'])])->limit(2)->count();
            $incoming = $names[mb_strtolower($note['name'])] ?? 0;

            return $inSoldly + $incoming === 1 || ($inSoldly === 1 && $incoming === 1); // one person, possibly in both (they merge)
        }

        return $this->findContact($agency, $note) !== null;
    }

    /** @param  array{email: string|null, mobile: string|null, name: string|null}  $note */
    private function findContact(Agency $agency, array $note): ?Contact
    {
        $owned = ['agency_id' => $agency->id, 'owner_user_id' => null];
        if ($note['email'] !== null && ($c = Contacts::owned($owned)->where('email', $note['email'])->first()) !== null) {
            return $c;
        }
        if ($note['mobile'] !== null && ($c = Contacts::owned($owned)->where('mobile', $note['mobile'])->first()) !== null) {
            return $c;
        }
        if ($note['email'] === null && $note['mobile'] === null && $note['name'] !== null) {
            $matches = Contacts::owned($owned)->whereRaw('lower(name) = ?', [mb_strtolower($note['name'])])->limit(2)->get();

            return $matches->count() === 1 ? $matches->first() : null; // two people with one name: we don't guess
        }

        return null;
    }

    /** Notes onto each contact's timeline; a re-run adds nothing twice. */
    private function importNotes(MoveImport $import, Agency $agency): int
    {
        $team = [];
        foreach (User::query()->whereIn('id', DB::table('agency_user')->where('agency_id', $agency->id)->where('status', 'active')->select('user_id'))->get(['id', 'name', 'email']) as $user) {
            $team[mb_strtolower((string) $user->email)] = $user->id;
            $team[mb_strtolower(trim((string) $user->name))] = $user->id;
        }
        $added = 0;
        foreach ($this->records($import, $agency, ['notes'], true)['rows'] as ['contact' => $contact, 'note' => $note]) {
            if ($contact === null) {
                continue;
            }
            $when = $note['date'] ?? $import->created_at;
            $exists = ContactActivity::query()->where('contact_id', $contact->id)->where('kind', $note['type'])->where('happened_at', $when)->where('body', $note['note'])->exists();
            if ($exists) {
                continue;
            }
            ContactActivity::query()->forceCreate([
                'agency_id' => $agency->id, 'contact_id' => $contact->id, 'user_id' => $note['agent'] !== null ? ($team[$note['agent']] ?? null) : null,
                'kind' => $note['type'], 'body' => $note['note'], 'happened_at' => $when, 'move_import_id' => $import->id,
            ]);
            $added++;
        }

        return $added;
    }

    /**
     * Open homes and enquiries onto each contact's timeline, linked to the listing when the address
     * is exactly one listing's. Silent: no conversation, no alert, no report counts (Sprint 34.3).
     *
     * @return array{open_homes: int, enquiries: int, linked: int}
     */
    private function importHistory(MoveImport $import, Agency $agency): array
    {
        $counts = ['open_homes' => 0, 'enquiries' => 0, 'linked' => 0];
        $homes = new HomeMatcher($agency->id);
        foreach ($this->records($import, $agency, Fields::HISTORY, true, $homes)['rows'] as ['contact' => $contact, 'note' => $note, 'listing_id' => $listingId]) {
            if ($contact === null || $note['date'] === null) {
                continue;
            }
            $exists = ContactActivity::query()->where('contact_id', $contact->id)->where('kind', $note['type'])->where('happened_at', $note['date'])->where('body', $note['note'])->exists();
            if ($exists) {
                continue;
            }
            ContactActivity::query()->forceCreate([
                'agency_id' => $agency->id, 'contact_id' => $contact->id, 'user_id' => null, 'kind' => $note['type'], 'outcome' => null,
                'body' => $note['note'], 'happened_at' => $note['date'], 'move_import_id' => $import->id, 'listing_id' => $listingId,
            ]);
            $counts[$note['type'] === 'open_home' ? 'open_homes' : 'enquiries']++;
            $counts['linked'] += $listingId !== null ? 1 : 0;
        }

        return $counts;
    }

    /**
     * A file's rows, without any that don't line up with its columns (those are only ever left out
     * once the agency has agreed, and are listed in the "left out" download).
     *
     * @param  array<string, mixed>  $file
     * @return array{0: list<string>, 1: array<int, list<string>>} rows keep their place, so row numbers stay true to the file
     */
    private function rows(array $file, ?string $data = null): array
    {
        [$headers, $rows] = Csv::read($data ?? (string) Storage::disk(self::DISK)->get((string) $file['path']));
        $bad = array_flip(Csv::misshapen($headers, $rows));

        return [$headers, array_filter($rows, fn (int $i) => ! isset($bad[$i + 2]), ARRAY_FILTER_USE_KEY)];
    }

    /** @return array<string, mixed> */
    private function previewFile(MoveImport $import, int $index): array
    {
        if ($import->status !== 'preview' || ! isset($import->files[$index])) {
            throw ValidationException::withMessages(['import' => 'That file is no longer in the preview.']);
        }

        return $import->files[$index];
    }

    private function dropSubImports(MoveImport $import): void
    {
        ContactImport::query()->whereIn('id', $import->contact_import_ids ?? [])->where('status', 'preview')->delete();
        if ($import->listing_import_id !== null) {
            ListingImport::query()->whereKey($import->listing_import_id)->where('status', 'preview')->delete();
        }
    }
}
