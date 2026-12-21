<?php

namespace App\Console\Commands;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Billing\Promo\PromoCode;
use App\Domain\Demo\Demo;
use App\Domain\Demo\DemoFixtures;
use App\Domain\Developer\DeveloperApps;
use App\Domain\Developer\Models\Developer;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Marketing\Models\TemplateDesigner;
use App\Domain\Partners\Models\Partner;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Demo\DemoController;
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
    /** The demo agency's email, which finds it (Sprint 52.4: the one-click demo agency uses it too). */
    public const AGENCY_EMAIL = 'hello@northbank.soldly.test';

    /** The demo agency's team: name, email, role, title. */
    public const TEAM = [
        ['Jess Morgan', 'jess@northbank.soldly.test', AgencyRole::Principal, 'Principal'],
        ['Olivia Chen', 'olivia@northbank.soldly.test', AgencyRole::Admin, 'Office manager'],
        ['Sam Reid', 'sam@northbank.soldly.test', AgencyRole::Agent, 'Sales agent'],
        ['Aisha Patel', 'aisha@northbank.soldly.test', AgencyRole::Agent, 'Sales agent'],
        ['Tom Lee', 'tom@northbank.soldly.test', AgencyRole::Assistant, 'Sales associate'],
    ];

    /** Sign-ins for the roles outside an agency (Sprint 48.9): name, email, role. */
    public const OTHERS = [
        ['Sophie Nguyen', 'sophie@support.soldly.test', 'support'],
        ['Liam Brooks', 'liam@partner.soldly.test', 'partner'],
        ['Nina Rossi', 'nina@designer.soldly.test', 'designer'],
        ['Dev Patel', 'dev@developer.soldly.test', 'developer'],
    ];

    /** A 10% code that ended yesterday (tester report, 19 Dec 2026). */
    public const ENDED_PROMO = 'ENDED10';

    protected $signature = 'soldly:demo:accounts';

    protected $description = 'Add any missing demo sign-ins for the agency roles (demo mode only)';

    public function handle(): int
    {
        if (! Demo::enabled()) {
            $this->error('Demo mode is off: demo accounts are only made on the demo site.');

            return self::FAILURE;
        }
        $agency = Agency::query()->where('email', self::AGENCY_EMAIL)->first();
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
        // The one-click buyer and seller (Sprint 48.28): a tester who deletes or renames one breaks the button for everyone.
        foreach (['seller', 'buyer'] as $key) {
            $role = DemoController::ROLES[$key];
            $user = User::query()->firstOrCreate(['email' => $role['email']], ['name' => $role['name'], 'password' => Hash::make('password')]);
            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            $rows[] = [$role['label'], $role['name'], $role['email'], $user->wasRecentlyCreated ? 'added' : 'already there'];
        }
        foreach (self::OTHERS as [$name, $email, $role]) {
            $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make('password')]);
            $added = $user->wasRecentlyCreated;
            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            $added = match ($role) {
                'support' => $this->ensure($user->platform_role === null, fn () => $user->forceFill(['platform_role' => PlatformRole::Support])->save()) || $added,
                'partner' => Partner::query()->firstOrCreate(['kind' => 'partner', 'user_id' => $user->id, 'agency_id' => null], ['code' => 'DEMOLIAM', 'status' => 'active'])->wasRecentlyCreated || $added,
                'designer' => TemplateDesigner::query()->firstOrCreate(['user_id' => $user->id], ['business_name' => 'Rossi Design Studio', 'status' => 'approved'])->wasRecentlyCreated || $added,
                default => Developer::query()->firstOrCreate(['user_id' => $user->id], ['business_name' => 'Harbour Apps', 'country' => 'AU', 'terms_version' => DeveloperApps::TERMS_VERSION, 'terms_accepted_at' => now(), 'status' => 'active'])->wasRecentlyCreated || $added,
            };
            $rows[] = [ucfirst($role), $name, $email, $added ? 'added' : 'already there'];
        }
        // A promo code that has already ended, on Soldly's own storefront and the demo agency's, so
        // testers can check that an ended code is refused: the form only takes future end dates.
        $ended = 0;
        // Soldly's own codes have no storefront (PromoCodes::find looks them up that way, and HQ's Promo codes
        // page lists them); an earlier version filed this one under the house storefront, where nothing finds it.
        foreach (Storefront::query()->where('is_house', true)->orWhere('agency_id', $agency->id)->get() as $storefront) {
            if ($storefront->is_house) {
                PromoCode::query()->where('storefront_id', $storefront->id)->where('code', self::ENDED_PROMO)->delete();
            }
            $promo = PromoCode::query()->firstOrCreate(['storefront_id' => $storefront->is_house ? null : $storefront->id, 'code' => self::ENDED_PROMO], [
                'description' => 'Demo: ended yesterday, for testing', 'kind' => 'percent', 'amount' => 1000,
                'starts_at' => now()->subMonth(), 'expires_at' => now()->subDay(),
            ]);
            $ended += $promo->wasRecentlyCreated ? 1 : 0;
        }
        // Sprint 48.28: what every test in the end-to-end guide needs, put back if testers changed it.
        $fixed = app(DemoFixtures::class)->ensure($agency);
        $this->table(['Role', 'Name', 'Email', ''], $rows);
        $this->line($fixed === [] ? 'Demo agency set-up: all in place.' : 'Demo agency set-up put back: '.implode('; ', $fixed).'.');
        $this->line('Ended promo code for testing: '.self::ENDED_PROMO.($ended > 0 ? ' (added)' : ' (already there)').'.');
        $this->line('Demo accounts sign in with the password "password", or with the one-click buttons on the sign-in page.');

        return self::SUCCESS;
    }

    /** Runs $change when $needed, and says whether it did. */
    private function ensure(bool $needed, callable $change): bool
    {
        if ($needed) {
            $change();
        }

        return $needed;
    }
}
