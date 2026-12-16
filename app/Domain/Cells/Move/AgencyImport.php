<?php

namespace App\Domain\Cells\Move;

use App\Domain\Cells\Cell;
use App\Domain\Cells\Directory;
use App\Domain\Cells\DirectorySync;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Adds a moved agency to this cell (Sprint 49.4), checks it arrived whole, and switches the directory.
 *
 * Owned rows go in with the same ids (cells number rows in separate ranges). Needed rows (people, suburbs,
 * plans …) are added when missing; a person who already has an account here with the same email keeps it,
 * and the moved rows are pointed at that account. Everything happens in one transaction: a failure leaves
 * this cell as it was.
 */
class AgencyImport
{
    public function __construct(private readonly SchemaGraph $schema, private readonly Directory $directory, private readonly DirectorySync $sync) {}

    /**
     * @param  array{manifest: array<string, mixed>, owned: array<string, list<array<string, mixed>>>, needed: array<string, list<array<string, mixed>>>}  $export
     * @return array{rows: int, added: int, people_matched: int}
     */
    public function import(array $export): array
    {
        $manifest = $export['manifest'];
        $agencyId = (int) $manifest['agency_id'];
        if ((string) $manifest['from_cell'] === Cell::id()) {
            throw new RuntimeException('This export was made in this cell.');
        }
        if (DB::table('agencies')->where('id', $agencyId)->exists()) {
            throw new RuntimeException("Agency {$agencyId} is already in this cell.");
        }
        foreach ($export['owned'] as $table => $rows) {
            $expected = $manifest['tables'][$table]['checksum'] ?? null;
            if ($expected !== AgencyExport::checksum($rows)) {
                throw new RuntimeException("The export file is damaged ({$table}); make it again.");
            }
        }

        $plan = $this->schema->insertOrder();
        $deferred = [];
        foreach ($plan['deferred'] as $d) {
            $deferred[$d['table']][] = $d['column'];
        }
        $userColumns = [];
        foreach ($this->schema->keys() as $k) {
            if ($k['parent'] === 'users') {
                $userColumns[$k['table']][] = $k['column'];
            }
        }

        return DB::transaction(function () use ($export, $plan, $deferred, $userColumns, $agencyId): array {
            $rows = $added = $matched = 0;
            $userMap = [];
            $later = [];

            // People who already have an account here (same email, other id) keep it.
            foreach ($export['needed']['users'] ?? [] as $row) {
                if (! DB::table('users')->where('id', $row['id'])->exists()
                    && ($same = DB::table('users')->whereRaw('lower(email) = lower(?)', [$row['email']])->value('id')) !== null) {
                    $userMap[(string) $row['id']] = (int) $same;
                    $matched++;
                }
            }

            foreach ($plan['order'] as $table) {
                foreach ($export['needed'][$table] ?? [] as $row) {
                    if ($table === 'users' && isset($userMap[(string) $row['id']])) {
                        continue;
                    }
                    $added += $this->insert($table, $this->remap($table, $row, $userColumns, $userMap), $deferred, $later, ignoreExisting: true);
                }
                foreach ($export['owned'][$table] ?? [] as $row) {
                    if ($table === 'agencies') {
                        $row['cell_move_status'] = null;
                        $row['cell_moved_to'] = null;
                    }
                    $rows += $this->insert($table, $this->remap($table, $row, $userColumns, $userMap), $deferred, $later, ignoreExisting: false);
                }
            }
            foreach ($later as [$table, $id, $values]) {
                DB::table($table)->where('id', $id)->update($values);
            }

            $this->verify($export, $userColumns, $userMap);
            $this->switchDirectory($agencyId, $export);

            return ['rows' => $rows, 'added' => $added, 'people_matched' => $matched];
        });
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, list<string>>  $deferred
     * @param  list<array{0: string, 1: mixed, 2: array<string, mixed>}>  $later
     */
    private function insert(string $table, array $row, array $deferred, array &$later, bool $ignoreExisting): int
    {
        $row = $this->restore($row);
        $hold = [];
        foreach ($deferred[$table] ?? [] as $column) {
            if (($row[$column] ?? null) !== null && array_key_exists('id', $row)) {
                $hold[$column] = $row[$column];
                $row[$column] = null;
            }
        }
        if ($ignoreExisting) {
            $inserted = DB::table($table)->insertOrIgnore($row);
        } else {
            DB::table($table)->insert($row);
            $inserted = 1;
        }
        if ($hold !== [] && $inserted > 0) {
            $later[] = [$table, $row['id'], $hold];
        }

        return $inserted;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, list<string>>  $userColumns
     * @param  array<string, int>  $userMap
     * @return array<string, mixed>
     */
    private function remap(string $table, array $row, array $userColumns, array $userMap): array
    {
        foreach ($userColumns[$table] ?? [] as $column) {
            if (isset($row[$column]) && isset($userMap[(string) $row[$column]])) {
                $row[$column] = (string) $userMap[(string) $row[$column]];
            }
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function restore(array $row): array
    {
        foreach ($row as $column => $value) {
            if (is_array($value) && isset($value['__bytes'])) {
                $row[$column] = DB::raw("decode('".base64_encode((string) base64_decode((string) $value['__bytes']))."', 'base64')");
            }
        }

        return $row;
    }

    /**
     * Reads the owned rows back and compares them with the export.
     *
     * @param  array{manifest: array<string, mixed>, owned: array<string, list<array<string, mixed>>>, needed: array<string, list<array<string, mixed>>>}  $export
     * @param  array<string, list<string>>  $userColumns
     * @param  array<string, int>  $userMap
     */
    private function verify(array $export, array $userColumns, array $userMap): void
    {
        foreach ($export['owned'] as $table => $rows) {
            $expected = array_map(fn ($row) => AgencyExport::normalise($this->remap($table, $table === 'agencies' ? array_merge($row, ['cell_move_status' => null, 'cell_moved_to' => null]) : $row, $userColumns, $userMap)), $rows);
            $ids = array_values(array_filter(array_map(fn ($row) => $row['id'] ?? null, $rows), fn ($id) => $id !== null));
            if (count($ids) !== count($rows)) {
                continue; // tables without ids: counted by the inserts above
            }
            $actual = [];
            foreach (array_chunk($ids, 2000) as $chunk) {
                foreach (DB::table($table)->whereIn('id', $chunk)->get() as $row) {
                    $actual[] = AgencyExport::normalise((array) $row);
                }
            }
            if (count($actual) !== count($rows) || AgencyExport::checksum($actual) !== AgencyExport::checksum($expected)) {
                throw new RuntimeException("{$table} did not arrive whole (".count($actual).' of '.count($rows).' rows); nothing was changed.');
            }
        }
    }

    /**
     * @param  array{manifest: array<string, mixed>, owned: array<string, list<array<string, mixed>>>, needed: array<string, list<array<string, mixed>>>}  $export
     */
    private function switchDirectory(int $agencyId, array $export): void
    {
        $agency = DB::table('agencies')->where('id', $agencyId)->first(['name', 'slug']);
        $this->directory->connection()->table('cell_agencies')->where('agency_id', $agencyId)->where('cell_id', (string) $export['manifest']['from_cell'])->delete();
        $this->directory->putAgency($agencyId, (string) ($agency->name ?? ''), isset($agency->slug) ? (string) $agency->slug : null);
        foreach ($this->sync->hostsForAgency($agencyId) as [$host, $kind, $ref]) {
            $this->directory->putHost($host, $kind, $ref);
        }
        $members = DB::table('agency_user')->where('agency_id', $agencyId)->pluck('user_id');
        foreach (DB::table('users')->whereIn('id', $members)->pluck('email') as $email) {
            $this->directory->putPerson((string) $email);
        }
    }
}
