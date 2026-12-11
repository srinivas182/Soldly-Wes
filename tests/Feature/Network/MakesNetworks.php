<?php

namespace Tests\Feature\Network;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Network\Models\MembershipType;
use App\Domain\Network\Models\Network;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\NetworkMembers;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;

/** A network agency with a storefront, and agents who have finished joining (Sprint 18 tests). */
trait MakesNetworks
{
    protected Agency $agency;

    protected Storefront $storefront;

    protected User $principal;

    protected Network $network;

    protected MembershipType $memberType;

    protected function makeNetwork(): void
    {
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Storefront::query()->firstOrCreate(['is_house' => true], ['name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Network', 'licence_number' => '123456', 'licence_state' => 'NSW']);
        $this->storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Network', 'slug' => 'harbour', 'primary_color' => '#1E3A5F']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->network = Network::query()->create(['agency_id' => $this->agency->id, 'enabled' => true, 'join_open' => true]);
        $this->memberType = MembershipType::query()->create(['agency_id' => $this->agency->id, 'name' => 'Member', 'monthly_fee_cents' => 0]);
    }

    /** An agent who has joined and is active. */
    protected function activeAgent(string $name = 'Jane Smith', string $state = 'NSW'): User
    {
        $user = User::factory()->create(['name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'.'.uniqid().'@example.test']);
        $member = NetworkMember::query()->create([
            'agency_id' => $this->agency->id, 'membership_type_id' => $this->memberType->id, 'status' => 'approved', 'name' => $name, 'email' => $user->email,
            'mobile' => '0400 111 222', 'state' => $state, 'licence_basis' => 'own', 'licence_kind' => 'Class 2 licence', 'licence_number' => '2012'.$user->id,
            'licence_expires_at' => now()->addYear()->toDateString(), 'applied_at' => now(),
        ]);
        $member->forceFill(['user_id' => $user->id, 'licence_checked_at' => now()])->save();
        app(NetworkMembers::class)->activate($member);

        return $user;
    }
}
