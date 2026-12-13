<?php

namespace App\Domain\Contact\Import;

use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactConsent;
use App\Domain\Contact\Phone;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Contacts from another CRM's CSV export (Mantis, Rex, VaultRE, AgentBox or a spreadsheet):
 * a dry run with the columns matched automatically, merging with contacts already in SoldSolo,
 * marketing consent only where the file records it, and undo for 7 days.
 */
class ContactImports
{
    public const MAX_ROWS = 20000;

    public const UNDO_DAYS = 7;

    /** Fields and the column headings CRMs use for them. */
    public const FIELDS = [
        'name' => ['name', 'full name', 'contact name', 'display name'],
        'first_name' => ['first name', 'firstname', 'given name', 'first'],
        'last_name' => ['last name', 'lastname', 'surname', 'family name', 'last'],
        'email' => ['email', 'email address', 'e-mail', 'email 1', 'primary email'],
        'mobile' => ['mobile', 'mobile phone', 'mobile number', 'phone', 'phone number', 'cell', 'phone mobile'],
        'kind' => ['type', 'contact type', 'category', 'classification', 'role'],
        'marketing' => ['marketing', 'marketing consent', 'subscribed', 'opt in', 'opted in', 'newsletter', 'email marketing', 'receive marketing'],
        'notes' => ['notes', 'note', 'comments'],
        // Sprint 34.1: what a CRM's full export also holds.
        'phone' => ['home phone', 'work phone', 'phone home', 'phone work', 'business phone', 'landline', 'other phone', 'phone 2'],
        'address' => ['address', 'postal address', 'street address', 'home address', 'residential address', 'mailing address'],
        'tags' => ['tags', 'categories', 'category list', 'groups', 'contact categories', 'labels', 'lists'],
        'agent' => ['agent', 'contact agent', 'assigned agent', 'assigned to', 'owner', 'contact owner', 'salesperson', 'staff', 'responsible agent', 'agent email'],
        'created' => ['created', 'date created', 'created date', 'created at', 'date added', 'added', 'first contact'],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** $agentId: an agent's own import (Sprint 33.1); the contacts become theirs. */
    public function preview(Agency $agency, string $csv, string $name, User $by, ?int $agentId = null): ContactImport
    {
        [$headers, $rows] = $this->read($csv);
        $columns = $this->guess($headers);
        if (($columns['email'] ?? null) === null && ($columns['mobile'] ?? null) === null) {
            throw ValidationException::withMessages(['file' => 'We could not find an email or mobile column. The first row must hold the column names.']);
        }
        $path = 'imports/'.$agency->id.'/contacts-'.Str::lower((string) Str::ulid()).'.csv';
        Storage::disk('local')->put($path, $csv);

        $import = ContactImport::query()->create([
            'agency_id' => $agency->id, 'created_by' => $by->id, 'agent_id' => $agentId, 'source_name' => Str::limit($name, 190, ''), 'file_path' => $path,
            'columns' => $columns, 'preview' => $this->plan($agency, $headers, $rows, $columns),
        ]);
        $this->audit->log('contact_import.previewed', $import, [], ['rows' => count($rows)], $by);

        return $import;
    }

    /**
     * Change the column matching and work out the plan again.
     *
     * @param  array<string, string|null>  $columns
     */
    public function remap(ContactImport $import, array $columns): void
    {
        [$headers, $rows] = $this->read((string) Storage::disk('local')->get($import->file_path));
        $columns = array_intersect_key($columns, self::FIELDS);
        $columns = array_map(fn ($c) => $c !== null && in_array($c, $headers, true) ? $c : null, $columns) + array_fill_keys(array_keys(self::FIELDS), null);
        $import->forceFill(['columns' => $columns, 'preview' => $this->plan(Agency::query()->findOrFail($import->agency_id), $headers, $rows, $columns)])->save();
    }

    public function run(ContactImport $import, User $by): void
    {
        if ($import->status !== 'preview') {
            throw ValidationException::withMessages(['import' => 'This import has already run.']);
        }
        [$headers, $rows] = $this->read((string) Storage::disk('local')->get($import->file_path));
        $owner = ['agency_id' => $import->agency_id, 'owner_user_id' => null];
        $summary = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'consents' => 0];
        $team = $this->team($import->agency_id);

        DB::transaction(function () use ($import, $headers, $rows, $owner, $team, &$summary): void {
            foreach ($rows as $row) {
                $data = $this->row($headers, $row, $import->columns ?? []);
                $extra = $this->extra($data, $team);
                $extra['agent_id'] = $import->agent_id ?? $extra['agent_id'];
                if ($data['email'] === null && $data['mobile'] === null) {
                    $summary['skipped']++;

                    continue;
                }
                $existing = null;
                if ($data['email'] !== null) {
                    $existing = Contacts::owned($owner)->where('email', $data['email'])->first();
                }
                if ($existing === null && $data['mobile'] !== null) {
                    $existing = Contacts::owned($owner)->where('mobile', $data['mobile'])->first();
                }
                $already = $existing !== null ? ContactImportItem::query()->where('contact_import_id', $import->id)->where('contact_id', $existing->id)->first() : null;
                $previous = $existing !== null && $already === null ? $this->snapshot($existing) : null;

                $contact = $existing ?? Contact::query()->create([...$owner, 'source' => 'import', 'kind' => $data['kind'], 'name' => $data['name'], 'email' => $data['email'], 'mobile' => $data['mobile'], 'notes' => $data['notes'], ...$extra]);
                if ($existing !== null) {
                    $existing->forceFill([
                        // Fill blanks only; tags are added to.
                        'agent_id' => $existing->agent_id ?? $extra['agent_id'], 'phone' => $existing->phone ?? $extra['phone'], 'address' => $existing->address ?? $extra['address'],
                        'first_contact_at' => $existing->first_contact_at ?? $extra['first_contact_at'],
                        'tags' => $extra['tags'] !== null ? array_values(array_unique([...($existing->tags ?? []), ...$extra['tags']])) : $existing->tags,
                        'name' => $existing->name ?? $data['name'], 'email' => $existing->email ?? $data['email'], 'mobile' => $existing->mobile ?? $data['mobile'],
                        'notes' => $data['notes'] !== null && ! str_contains((string) $existing->notes, $data['notes']) ? trim(($existing->notes ?? '')."\n".$data['notes']) : $existing->notes,
                    ])->save();
                }
                $consentId = null;
                if ($data['marketing'] && ! $contact->consents()->where('purpose', 'marketing')->whereNull('withdrawn_at')->exists() && $contact->opted_out_at === null) {
                    $consentId = ContactConsent::query()->create(['contact_id' => $contact->id, 'purpose' => 'marketing', 'source' => 'import: '.Str::limit($import->source_name, 50, ''), 'given_at' => now()])->id;
                    $summary['consents']++;
                }
                if ($already === null) {
                    ContactImportItem::query()->create(['contact_import_id' => $import->id, 'contact_id' => $contact->id, 'action' => $existing === null ? 'created' : 'updated', 'previous' => ['fields' => $previous, 'consent_id' => $consentId]]);
                    $summary[$existing === null ? 'created' : 'updated']++;
                }
            }
            $import->forceFill(['status' => 'done', 'summary' => $summary, 'undo_until' => now()->addDays(self::UNDO_DAYS)])->save();
        });
        $this->audit->log('contact_import.done', $import, [], $summary, $by);
    }

    public function undo(ContactImport $import, User $by): int
    {
        if (! $import->canUndo()) {
            throw ValidationException::withMessages(['import' => 'This import can no longer be undone.']);
        }
        $count = 0;
        DB::transaction(function () use ($import, &$count): void {
            foreach (ContactImportItem::query()->where('contact_import_id', $import->id)->get() as $item) {
                $contact = Contact::query()->whereKey($item->contact_id)->first();
                if ($contact === null) {
                    continue;
                }
                $consentId = $item->previous['consent_id'] ?? null;
                if ($consentId !== null) {
                    ContactConsent::query()->whereKey($consentId)->delete();
                }
                if ($item->action === 'created' && ! DB::table('conversations')->where('contact_id', $contact->id)->exists()) {
                    $contact->forceDelete();
                } elseif ($item->action === 'updated' && is_array($item->previous['fields'] ?? null)) {
                    $fields = $item->previous['fields'];
                    if (array_key_exists('first_contact_at', $fields) && $fields['first_contact_at'] !== null) {
                        $fields['first_contact_at'] = Carbon::parse((string) $fields['first_contact_at']);
                    }
                    $contact->forceFill($fields)->save();
                }
                $count++;
            }
            $import->forceFill(['status' => 'undone'])->save();
        });
        $this->audit->log('contact_import.undone', $import, [], ['contacts' => $count], $by);

        return $count;
    }

    /**
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    private function read(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv; // byte-order mark
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = (string) mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($csv, "\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $d) => substr_count($first, $d))->first();
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'We could not read that file.']);
        }
        fwrite($handle, $csv);
        rewind($handle);
        $headers = array_map(fn ($h) => trim((string) $h), fgetcsv($handle, null, (string) $delimiter, '"', '') ?: []);
        $rows = [];
        while (($row = fgetcsv($handle, null, (string) $delimiter, '"', '')) !== false) {
            if ($row === [null] || implode('', array_map('strval', $row)) === '') {
                continue;
            }
            $rows[] = array_map(fn ($v) => trim((string) $v), $row);
            if (count($rows) > self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => 'The file has more than 20,000 contacts. Split it and import each part.']);
            }
        }
        fclose($handle);
        if ($headers === [] || $rows === []) {
            throw ValidationException::withMessages(['file' => 'We found no contacts in that file.']);
        }

        return [$headers, $rows];
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, string|null>
     */
    private function guess(array $headers): array
    {
        $columns = [];
        foreach (self::FIELDS as $field => $names) {
            $columns[$field] = null;
            foreach ($headers as $header) {
                if (in_array(strtolower(trim(preg_replace('/[_\-.]+/', ' ', $header) ?? $header)), $names, true)) {
                    $columns[$field] = $header;
                    break;
                }
            }
        }

        return $columns;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     * @param  array<string, string|null>  $columns
     * @return array<string, mixed>
     */
    private function plan(Agency $agency, array $headers, array $rows, array $columns): array
    {
        $owner = ['agency_id' => $agency->id, 'owner_user_id' => null];
        $emails = Contacts::owned($owner)->whereNotNull('email')->pluck('email')->flip();
        $mobiles = Contacts::owned($owner)->whereNotNull('mobile')->pluck('mobile')->flip();
        $seen = [];
        $counts = ['new' => 0, 'merge' => 0, 'skip' => 0, 'marketing' => 0];
        $sample = [];
        foreach ($rows as $i => $row) {
            $data = $this->row($headers, $row, $columns);
            $key = $data['email'] ?? $data['mobile'];
            $action = match (true) {
                $key === null => 'skip',
                isset($seen[$key]) || ($data['email'] !== null && isset($emails[$data['email']])) || ($data['mobile'] !== null && isset($mobiles[$data['mobile']])) => 'merge',
                default => 'new',
            };
            if ($key !== null) {
                $seen[$key] = true;
            }
            $counts[$action]++;
            $counts['marketing'] += $data['marketing'] && $action !== 'skip' ? 1 : 0;
            if (count($sample) < 50) {
                $sample[] = ['row' => $i + 2, 'name' => $data['name'], 'email' => $data['email'], 'mobile' => Phone::display($data['mobile']), 'kind' => $data['kind'], 'marketing' => $data['marketing'], 'action' => $action,
                    'reason' => $action === 'skip' ? 'No email or mobile' : null];
            }
        }

        return ['headers' => $headers, 'counts' => $counts, 'rows' => $sample, 'total' => count($rows)];
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $row
     * @param  array<string, string|null>  $columns
     * @return array{name: string|null, email: string|null, mobile: string|null, kind: string, marketing: bool, notes: string|null, phone: string|null, address: string|null, tags: string|null, agent: string|null, created: string|null}
     */
    private function row(array $headers, array $row, array $columns): array
    {
        $get = function (string $field) use ($headers, $row, $columns): ?string {
            $column = $columns[$field] ?? null;
            $index = $column !== null ? array_search($column, $headers, true) : false;
            $value = $index !== false ? trim((string) ($row[$index] ?? '')) : '';

            return $value !== '' ? $value : null;
        };
        $name = $get('name') ?? (trim(($get('first_name') ?? '').' '.($get('last_name') ?? '')) ?: null);
        $email = $get('email');
        $email = $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($email) : null;
        $kindText = strtolower((string) $get('kind'));
        $kind = match (true) {
            str_contains($kindText, 'vendor') || str_contains($kindText, 'seller') || str_contains($kindText, 'owner') || str_contains($kindText, 'landlord') => 'vendor',
            $kindText === '' || str_contains($kindText, 'buyer') || str_contains($kindText, 'purchaser') || str_contains($kindText, 'prospect') => 'buyer',
            default => 'other',
        };
        $marketing = in_array(strtolower((string) $get('marketing')), ['yes', 'y', 'true', '1', 'subscribed', 'opted in', 'opt in'], true);

        return ['name' => $name !== null ? mb_substr($name, 0, 160) : null, 'email' => $email, 'mobile' => Phone::normalise($get('mobile')), 'kind' => $kind, 'marketing' => $marketing, 'notes' => $get('notes'),
            'phone' => $get('phone'), 'address' => $get('address'), 'tags' => $get('tags'), 'agent' => $get('agent'), 'created' => $get('created')];
    }

    /**
     * The team, by lower-case email and name, to find the agent who looks after a contact.
     *
     * @return array<string, int>
     */
    private function team(int $agencyId): array
    {
        $team = [];
        foreach (User::query()->whereIn('id', DB::table('agency_user')->where('agency_id', $agencyId)->where('status', 'active')->select('user_id'))->get(['id', 'name', 'email']) as $user) {
            $team[mb_strtolower((string) $user->email)] = $user->id;
            $team[mb_strtolower(trim((string) $user->name))] = $user->id;
        }

        return $team;
    }

    /**
     * Sprint 34.1: the other phone, address, tags, agent and first-contact date, ready to save.
     *
     * @param  array{phone: string|null, address: string|null, tags: string|null, agent: string|null, created: string|null}  $data
     * @param  array<string, int>  $team
     * @return array{agent_id: int|null, phone: string|null, address: string|null, tags: list<string>|null, first_contact_at: Carbon|null}
     */
    private function extra(array $data, array $team): array
    {
        $tags = $data['tags'] !== null ? array_values(array_unique(array_filter(array_map(fn ($t) => mb_substr(trim($t), 0, 40), preg_split('/[;,|]/', $data['tags']) ?: [])))) : [];
        $created = null;
        if ($data['created'] !== null) {
            try {
                // Australian exports write day first (13/12/2026).
                $created = preg_match('#^\d{1,2}/\d{1,2}/\d{2,4}#', $data['created']) === 1
                    ? Carbon::createFromFormat(strlen(explode(' ', $data['created'])[0]) > 8 ? 'd/m/Y' : 'd/m/y', explode(' ', $data['created'])[0], 'Australia/Sydney')?->startOfDay()
                    : Carbon::parse($data['created'], 'Australia/Sydney');
            } catch (\Throwable) {
                $created = null;
            }
            $created = $created !== null && $created->isPast() && $created->year > 1970 ? $created->utc() : null;
        }

        return [
            'agent_id' => $data['agent'] !== null ? ($team[mb_strtolower(trim($data['agent']))] ?? null) : null,
            'phone' => Phone::normalise($data['phone']) ?? ($data['phone'] !== null ? mb_substr($data['phone'], 0, 20) : null),
            'address' => $data['address'] !== null ? mb_substr($data['address'], 0, 255) : null,
            'tags' => $tags !== [] ? array_slice($tags, 0, 30) : null,
            'first_contact_at' => $created,
        ];
    }

    /** @return array<string, mixed> */
    private function snapshot(Contact $contact): array
    {
        return [...$contact->only(['name', 'email', 'mobile', 'kind', 'notes', 'agent_id', 'phone', 'address', 'tags']), 'first_contact_at' => $contact->first_contact_at?->toIso8601String()];
    }
}
