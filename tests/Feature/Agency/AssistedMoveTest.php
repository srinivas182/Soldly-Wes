<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Move\Assist\SupportAccessEnded;
use App\Domain\Agency\Move\Assist\SupportGrant;
use App\Domain\Agency\Move\Assist\SupportMoreTimeRequested;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 34.5: assisted moves, done by Soldly's team with the agency watching. */
class AssistedMoveTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'imports.verified_vendors' => ['rex']]);
        Storage::fake('local');
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->agency = Agency::factory()->create(['name' => 'Bay Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Bay', 'slug' => 'bay']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->staff = User::factory()->support()->withTwoFactor()->create(['name' => 'Jade Nguyen']);
    }

    private function ask(): SupportGrant
    {
        $this->actingAs($this->principal)->post('/agency/move/assist', ['scope' => ['contacts', 'listings'], 'notes' => 'Our Rex export is ready', 'agree' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();

        return SupportGrant::query()->sole();
    }

    public function test_the_principal_gives_access_for_seven_days_and_only_the_principal_can(): void
    {
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->post('/agency/move/assist', ['scope' => ['contacts'], 'agree' => '1'])->assertForbidden();
        $this->actingAs($this->principal)->post('/agency/move/assist', ['scope' => ['contacts']])->assertSessionHasErrors('agree');

        $grant = $this->ask();
        $this->assertTrue($grant->isOpen());
        $this->assertEqualsWithDelta(now()->addDays(7)->getTimestamp(), $grant->access_until->getTimestamp(), 5);
        $this->assertSame(0, $grant->price_cents); // free while we launch

        $this->actingAs($this->principal)->get('/agency/move')->assertInertia(fn (AssertableInertia $page) => $page->where('assist.grant.open', true)->where('assist.price_cents', 0));
    }

    public function test_support_works_in_the_back_office_with_a_banner_and_only_the_move_steps(): void
    {
        $grant = $this->ask();
        $this->actingAs($this->staff)->get('/admin/moves')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('assisted.0.agency', 'Bay Realty')->where('assisted.0.status', 'active'));

        $this->actingAs($this->staff)->post("/admin/moves/{$grant->id}/enter")->assertRedirect('/agency/move');
        $this->assertSame($this->staff->id, $grant->refresh()->assigned_to);

        $this->actingAs($this->staff)->get('/agency/move')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.support.agency', 'Bay Realty')->where('assist.is_support', true));

        // A move step: bringing the data in.
        $csv = UploadedFile::fake()->createWithContent('contacts.csv', "Name,Email\nJane Citizen,jane@example.com\n");
        $this->actingAs($this->staff)->post('/agency/move/import', ['vendor' => 'rex', 'files' => [$csv]])->assertRedirect('/agency/move/import');

        // The principal's decisions are refused, whatever the page.
        $this->actingAs($this->staff)->post('/agency/move/go-live')->assertForbidden();
        $this->actingAs($this->staff)->get('/agency/billing')->assertForbidden();
        $this->actingAs($this->staff)->get('/agency/contacts/export')->assertForbidden();
        $this->actingAs($this->staff)->post("/agency/move/assist/{$grant->id}/renew")->assertForbidden();

        // The agency sees what was done, by whom.
        $this->actingAs($this->principal)->get('/agency/move')->assertInertia(fn (AssertableInertia $page) => $page->where('assist.grant.activity.0.who', Brand::name().' support (Jade)')
            ->where('assist.grant.activity.0.did', 'read your files'));

        $this->actingAs($this->staff)->post('/support/leave')->assertRedirect('/admin/moves');
        $this->actingAs($this->staff)->get('/agency/move')->assertForbidden(); // not a member of the agency
    }

    public function test_the_principal_ends_access_at_any_time_and_gets_a_summary(): void
    {
        $grant = $this->ask();
        $this->actingAs($this->staff)->post("/admin/moves/{$grant->id}/enter");
        $this->actingAs($this->staff)->post('/agency/move/import', ['vendor' => 'rex', 'files' => [UploadedFile::fake()->createWithContent('c.csv', "Email\na@example.com\n")]]);

        $this->actingAs($this->principal)->post("/agency/move/assist/{$grant->id}/end")->assertRedirect();
        $this->assertSame('ended', $grant->refresh()->status);
        Notification::assertSentTo($this->principal, SupportAccessEnded::class, fn (SupportAccessEnded $n) => $n->activity !== []
            && str_contains(implode(' ', $n->toMail($this->principal)->introLines), Brand::name().' support (Jade) read your files'));

        $this->actingAs($this->staff)->get('/agency/move')->assertForbidden(); // the session ends with the access
        $this->actingAs($this->staff)->post("/admin/moves/{$grant->id}/enter")->assertSessionHasErrors('grant');
    }

    public function test_access_runs_out_after_seven_days_unless_the_principal_gives_more(): void
    {
        $grant = $this->ask();
        $this->actingAs($this->staff)->post("/admin/moves/{$grant->id}/more-time")->assertRedirect();
        Notification::assertSentTo($this->principal, SupportMoreTimeRequested::class);

        $this->travel(6)->days();
        $this->actingAs($this->principal)->post("/agency/move/assist/{$grant->id}/renew")->assertRedirect();
        $this->assertEqualsWithDelta(now()->addDays(8)->getTimestamp(), $grant->refresh()->access_until->getTimestamp(), 5);
        $this->assertNull($grant->more_time_requested_at);

        $this->travel(9)->days();
        $this->artisan('soldly:support:expire')->assertSuccessful();
        $this->assertSame('expired', $grant->refresh()->status);
        Notification::assertSentTo($this->principal, SupportAccessEnded::class);
    }

    public function test_another_agency_cannot_touch_this_access(): void
    {
        $grant = $this->ask();
        $other = Agency::factory()->create();
        $boss = User::factory()->memberOf($other, AgencyRole::Principal)->create();
        $this->actingAs($boss)->post("/agency/move/assist/{$grant->id}/end")->assertNotFound();
        $this->assertSame('active', $grant->refresh()->status);
    }
}
