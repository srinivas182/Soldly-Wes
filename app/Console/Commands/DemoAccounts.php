<?php

namespace App\Console\Commands;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Demo\Demo;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Makes sure the demo has a sign-in for every agency role (Sprint 48.8), without resetting anything: it only
 * adds what is missing. Demo mode only. Lists the accounts for the test guides.
 */
class DemoAccounts extends Command
{
    /** The demo agency's team: name, email, role, title. */
    public const TEAM = [
        ['Jess Morgan', 'jess@northbank.soldly.test', AgencyRole::Principal, 'Principal'],
        ['Olivia Chen', 'olivia@northbank.soldly.test', AgencyRole::Admin, 'Office manager'],
        ['Sam Reid', 'sam@northbank.soldly.test', AgencyRole::Agent, 'Sales agent'],
        ['Aisha Patel', 'aisha@northbank.soldly.test', AgencyRole::Agent, 'Sales agent'],
        ['Tom Lee', 'tom@northbank.soldly.test', AgencyRole::Assistant, 'Sales associate'],
    ];

    protected $signature = 'soldly:demo:accounts';

    protected $description = 'Add any missing demo sign-ins for the agency roles (demo mode only)';

    public function handle(): int
    {
        if (! Demo::enabled()) {
            $this->error('Demo mode is off: demo accounts are only made on the demo site.');

            return self::FAILURE;
        }
        $agency = Agency::query()->where('email', 'hello@northbank.soldly.test')->first();
        if ($agency === null) {
            $this->warn('The demo agency is not there yet; run the demo seeder first.');

            return self::SUCCESS;
        }
        $office = $agency->offices()->orderByDesc('is_head_office')->first();
        $rows = [];
        foreach (self::TEAM as [$name, $email, $role, $title]) {
            $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make('password')]);
            $added = $user->wasRecentlyCreated;
            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            $membership = $user->memberships()->where('agency_id', $agency->id)->first();
            if ($membership === null) {
                $user->memberships()->create(['agency_id' => $agency->id, 'role' => $role, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
                $added = true;
            }
            AgentProfile::query()->firstOrCreate(['agency_id' => $agency->id, 'user_id' => $user->id],
                ['office_id' => $office?->id, 'slug' => Str::slug($name), 'title' => $title, 'licence_state' => 'QLD']);
            $rows[] = [$role->label(), $name, $email, $added ? 'added' : 'already there'];
        }
        $this->table(['Role', 'Name', 'Email', ''], $rows);
        $this->line('Demo accounts sign in with the password "password", or with the one-click buttons on the sign-in page.');

        return self::SUCCESS;
    }
}
