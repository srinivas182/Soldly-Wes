<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupportingRecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_credentials_are_encrypted_and_never_serialised(): void
    {
        $this->seed(PortalSeeder::class);
        $agency = Agency::factory()->create();
        $rea = Portal::query()->where('key', 'rea')->firstOrFail();

        $account = AgencyPortalAccount::query()->create([
            'agency_id' => $agency->id,
            'portal_id' => $rea->id,
            'credentials' => ['client_id' => 'abc', 'client_secret' => 'super-secret'],
        ]);

        $raw = (string) DB::table('agency_portal_accounts')->where('id', $account->id)->value('credentials');
        $this->assertStringNotContainsString('super-secret', $raw);
        $this->assertSame('super-secret', $account->refresh()->credentials['client_secret'] ?? null);
        $this->assertArrayNotHasKey('credentials', $account->toArray());
    }

    public function test_portal_seeder_is_safe_to_run_again(): void
    {
        $this->seed(PortalSeeder::class);
        $this->seed(PortalSeeder::class);

        $this->assertSame(61, Portal::query()->count()); // socialrealestate.ai, 8 main portals and the directory (Sprint 5.2, 5.2b)
        $this->assertSame('Domain', Portal::query()->where('key', 'domain')->value('name'));
    }

    public function test_enquiry_response_time_in_minutes(): void
    {
        $enquiry = Enquiry::factory()->create(['received_at' => now()->subMinutes(30), 'first_replied_at' => now()->subMinutes(16)]);

        $this->assertSame(14, $enquiry->responseMinutes());
        $this->assertNull(Enquiry::factory()->create()->responseMinutes());
    }

    public function test_agent_licence_expiry_warning(): void
    {
        $agency = Agency::factory()->create();
        $profile = AgentProfile::query()->create([
            'agency_id' => $agency->id,
            'user_id' => User::factory()->create()->id,
            'slug' => 'sam-reid',
            'licence_expires_at' => now()->addDays(20),
        ]);

        $this->assertTrue($profile->licenceExpiresWithin(30));
        $this->assertFalse($profile->licenceExpiresWithin(10));
    }
}
