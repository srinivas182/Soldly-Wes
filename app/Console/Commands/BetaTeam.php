<?php

namespace App\Console\Commands;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Onboarding\AgencySignUp;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Notifications\BetaInvitation;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * The beta team (Sprint 27.1): one test agency, made through the normal sign-up and approved as
 * SoldSolo would, and an account for every role so the team can test SoldSolo end to end on the
 * live site. Run again, it keeps everything and gives fresh set-password links. Nobody's password
 * is ever chosen or shown by the command.
 */
class BetaTeam extends Command
{
    protected $signature = 'soldly:beta:team
        {inbox : The team inbox, e.g. qa@yourcompany.com. Each account uses a "+role" alias of it, so every email arrives there}
        {--agency=Beta Test Realty : Name of the test agency}
        {--state=QLD : The agency\'s state}
        {--trial-days=90 : Length of the agency\'s free trial}
        {--as=* : A real address for one role, e.g. --as=principal:jess@agency.com.au}
        {--send : Email each person their set-password link instead of printing the links}
        {--password= : Demo site only: give every account this password instead of set-password links}';

    protected $description = 'Create the beta test agency and an account for every role, with one-time set-password links';

    /** Role key => [name, what they test, kind, agency role or null]. */
    public const ROLES = [
        'support' => ['Beta Support', 'SoldSolo support staff (read-only admin)', 'staff', null],
        'principal' => ['Beta Principal', 'Agency principal: settings, team, billing, packages, portals', 'agency', AgencyRole::Principal],
        'admin' => ['Beta Office Admin', 'Agency admin: settings and team, no billing', 'agency', AgencyRole::Admin],
        'agent' => ['Beta Agent One', 'Sales agent: inbox, pipeline, listings, open homes, offers, Get Help jobs', 'agency', AgencyRole::Agent],
        'agent2' => ['Beta Agent Two', 'Second sales agent: lead routing and cover', 'agency', AgencyRole::Agent],
        'assistant' => ['Beta Assistant', 'Agency assistant: helps, cannot sell', 'agency', AgencyRole::Assistant],
        'seller' => ['Beta Seller', 'Private seller on SoldSolo Homes', 'house', null],
        'seller2' => ['Beta Agency Seller', 'Private seller on the test agency\'s storefront', 'storefront', null],
        'buyer' => ['Beta Buyer', 'Buyer: search, alerts, inspections, offers', 'buyer', null],
        'buyer2' => ['Beta Buyer Two', 'Second buyer: competing offers, best and final', 'buyer', null],
    ];

    public function handle(AgencySignUp $signUp): int
    {
        $inbox = Str::lower(trim((string) $this->argument('inbox')));
        if (filter_var($inbox, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Enter a valid team inbox, e.g. qa@yourcompany.com.');

            return self::FAILURE;
        }
        $emails = $this->emails($inbox);
        if ($emails === null) {
            return self::FAILURE;
        }
        foreach ($emails as $role => $email) {
            $existing = User::query()->where('email', $email)->first();
            if ($existing?->isSuperAdmin() === true || ($existing?->isPlatformStaff() === true && $role !== 'support')) {
                $this->error("{$email} is already ".Brand::name()." staff, so it can't be the beta {$role}. Use another address with --as={$role}:email.");

                return self::FAILURE;
            }
        }
        $password = $this->option('password');
        if ($password !== null) {
            if (! config('soldly.demo.enabled')) {
                $this->error('--password is for the demo site only. On the live site each person chooses their own password from the link.');

                return self::FAILURE;
            }
            if (mb_strlen((string) $password) < 8) {
                $this->error('Use a password of at least 8 characters.');

                return self::FAILURE;
            }
        }
        $plan = AgencyPlan::query()->where('slug', 'pro')->first() ?? AgencyPlan::query()->orderBy('id')->first();
        $house = Storefront::query()->where('is_house', true)->first();
        if ($plan === null || $house === null) {
            $this->error(Brand::name().'\'s plans or its own storefront are missing. Run the database seeders first.');

            return self::FAILURE;
        }

        [$agency, $users] = DB::transaction(function () use ($emails, $signUp, $plan, $house): array {
            $users = [];
            foreach ($emails as $role => $email) {
                $users[$role] = $this->user($email, self::ROLES[$role][0]);
            }
            $agency = $this->agency($users['principal'], $signUp, $plan);
            $storefront = Storefront::query()->where('agency_id', $agency->id)->firstOrFail();

            foreach (self::ROLES as $role => [, , $kind, $agencyRole]) {
                $user = $users[$role];
                match ($kind) {
                    'staff' => $user->forceFill(['platform_role' => PlatformRole::Support])->save(),
                    'agency' => $this->member($agency, $user, $agencyRole),
                    'house' => $user->forceFill(['storefront_id' => $house->id])->save(),
                    'storefront' => $user->forceFill(['storefront_id' => $storefront->id])->save(),
                    default => null,
                };
            }

            return [$agency, $users];
        });

        $storefront = Storefront::query()->where('agency_id', $agency->id)->firstOrFail();
        $this->info("{$agency->name} is ready: active, licence checked, free trial until ".$agency->subscription?->trial_ends_at?->timezone('Australia/Sydney')->format('j M Y').'.');
        $this->line('Agency storefront: '.$storefront->url().'   '.Brand::name().' Homes: '.$house->url().'   Sign in: '.rtrim((string) config('app.url'), '/').'/login');
        $this->line('');

        $rows = [];
        if ($password !== null) {
            foreach ($users as $role => $user) {
                $user->forceFill(['password' => Hash::make((string) $password)])->save();
                $rows[] = [$role, $user->name, $user->email, self::ROLES[$role][1], 'The password you gave'];
            }
            $this->table(['Role', 'Name', 'Email', 'Tests', 'Password'], $rows);
            $code = config('soldly.demo.test_two_factor_code');
            $this->line('');
            $this->line(filled($code) ? 'Two-step login on the demo site uses the test code set in SOLDLY_TEST_TWO_FACTOR_CODE.' : 'Two-step login: set SOLDLY_TEST_TWO_FACTOR_CODE to a six-digit code for a fixed test code.');
            $this->line('Super admin: use your own account (php artisan soldly:admin <email>).');

            return self::SUCCESS;
        }
        foreach ($users as $role => $user) {
            $link = url(route('password.reset', ['token' => Password::createToken($user), 'email' => $user->email], false));
            if ($this->option('send')) {
                $user->notify(new BetaInvitation($link, self::ROLES[$role][1], $agency->name));
            }
            $rows[] = [$role, $user->name, $user->email, self::ROLES[$role][1], $this->option('send') ? 'Emailed' : $link];
        }
        $this->table(['Role', 'Name', 'Email', 'Tests', $this->option('send') ? 'Set-password link' : 'Set-password link (works once, 60 minutes)'], $rows);
        $this->line('');
        $this->line('Super admin: use your own account (php artisan soldly:admin <email>). Run this command again for fresh links.');

        return self::SUCCESS;
    }

    /** @return array<string, string>|null role => address */
    private function emails(string $inbox): ?array
    {
        [$local, $domain] = explode('@', $inbox, 2);
        $local = Str::before($local, '+');
        $emails = [];
        foreach (array_keys(self::ROLES) as $role) {
            $emails[$role] = "{$local}+beta-{$role}@{$domain}";
        }
        foreach ((array) $this->option('as') as $pair) {
            [$role, $email] = array_pad(explode(':', (string) $pair, 2), 2, '');
            $email = Str::lower(trim($email));
            if (! array_key_exists($role, self::ROLES) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $this->error('Use --as=role:email with one of: '.implode(', ', array_keys(self::ROLES)).'.');

                return null;
            }
            $emails[$role] = $email;
        }
        if (count(array_unique($emails)) !== count($emails)) {
            $this->error('Each role needs its own address.');

            return null;
        }

        return $emails;
    }

    private function user(string $email, string $name): User
    {
        $user = User::query()->where('email', $email)->first()
            ?? User::query()->create(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::password(64))]);
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();

        return $user;
    }

    /** Made through the normal sign-up, then approved as SoldSolo would. */
    private function agency(User $principal, AgencySignUp $signUp, AgencyPlan $plan): Agency
    {
        $name = (string) $this->option('agency');
        $agency = Agency::query()->where('name', $name)->first()
            ?? $signUp->handle($principal, ['name' => $name, 'abn' => '', 'legal_name' => $name.' (test agency)', 'licence_number' => 'BETA-TEST',
                'licence_state' => strtoupper((string) $this->option('state')), 'phone' => null], $plan, BillingInterval::Month, null);
        $agency->forceFill(['status' => AgencyStatus::Active, 'licence_verified_at' => $agency->licence_verified_at ?? now()])->save();
        AgencySubscription::query()->where('agency_id', $agency->id)->whereNull('stripe_subscription_id')
            ->update(['trial_ends_at' => now()->addDays(max(1, (int) $this->option('trial-days')))]);

        return $agency->refresh();
    }

    private function member(Agency $agency, User $user, ?AgencyRole $role): void
    {
        $user->memberships()->updateOrCreate(['agency_id' => $agency->id], ['role' => $role, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        if ($role !== null && $role->canSell()) {
            AgentProfile::query()->firstOrCreate(['agency_id' => $agency->id, 'user_id' => $user->id],
                ['slug' => Str::slug($user->name).'-'.$user->id, 'title' => $role === AgencyRole::Principal ? 'Principal' : 'Sales agent', 'licence_state' => $agency->licence_state]);
        }
    }
}
