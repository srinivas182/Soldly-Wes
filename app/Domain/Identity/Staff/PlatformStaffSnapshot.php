<?php

namespace App\Domain\Identity\Staff;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps SoldSolo staff sign-ins through the nightly demo rebuild (Sprint 19.1). The rebuild empties
 * the database; without this the super admin's password and two-step login would be lost every
 * night. Values are copied as stored (hashes and encrypted secrets are never decrypted).
 */
class PlatformStaffSnapshot
{
    private const COLUMNS = ['name', 'email', 'password', 'platform_role', 'email_verified_at',
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_used_step'];

    /**
     * @return list<array<string, mixed>>
     */
    public function take(): array
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'platform_role')) {
            return [];
        }

        $staff = [];
        foreach (DB::table('users')->whereNotNull('platform_role')->get($this->columns()) as $row) {
            /** @var array<string, mixed> $values */
            $values = (array) $row;
            $staff[] = $values;
        }

        return $staff;
    }

    /**
     * @param  list<array<string, mixed>>  $staff
     */
    public function restore(array $staff): int
    {
        $now = now();
        foreach ($staff as $row) {
            $row = array_intersect_key($row, array_flip($this->columns()));
            if (DB::table('users')->where('email', $row['email'])->exists()) {
                DB::table('users')->where('email', $row['email'])->update([...$row, 'updated_at' => $now]);
            } else {
                DB::table('users')->insert([...$row, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        return count($staff);
    }

    /**
     * @return list<string>
     */
    private function columns(): array
    {
        return array_values(array_filter(self::COLUMNS, fn (string $c) => Schema::hasColumn('users', $c)));
    }
}
