<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Tenancy\BelongsToAgency;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Middleware\SetCurrentAgency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TenancyTestRecord extends Model
{
    use BelongsToAgency;

    protected $table = 'tenancy_test_records';

    protected $guarded = [];
}

class TenancyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenancy_test_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained();
            $table->string('title');
            $table->timestamps();
        });
    }

    public function test_records_are_limited_to_the_current_agency(): void
    {
        [$north, $south] = Agency::factory()->count(2)->create();
        $current = app(CurrentAgency::class);

        $current->actingAs($north, fn () => TenancyTestRecord::query()->create(['title' => 'North listing']));
        $current->actingAs($south, fn () => TenancyTestRecord::query()->create(['title' => 'South listing']));

        $this->assertSame(['North listing'], $current->actingAs($north, fn () => TenancyTestRecord::query()->pluck('title')->all()));
        $this->assertSame(['South listing'], $current->actingAs($south, fn () => TenancyTestRecord::query()->pluck('title')->all()));
        $this->assertNull($current->actingAs($north, fn () => TenancyTestRecord::query()->where('title', 'South listing')->first()));
    }

    public function test_new_records_take_the_current_agency(): void
    {
        $agency = Agency::factory()->create();

        $record = app(CurrentAgency::class)->actingAs($agency, fn () => TenancyTestRecord::query()->create(['title' => 'Auto']));

        $this->assertSame($agency->id, $record->agency_id);
    }

    public function test_system_code_can_query_across_agencies(): void
    {
        [$north, $south] = Agency::factory()->count(2)->create();
        TenancyTestRecord::query()->create(['title' => 'A', 'agency_id' => $north->id]);
        TenancyTestRecord::query()->create(['title' => 'B', 'agency_id' => $south->id]);

        $count = app(CurrentAgency::class)->actingAs($north, fn () => TenancyTestRecord::acrossAgencies()->count());

        $this->assertSame(2, $count);
    }

    public function test_middleware_picks_the_members_agency_and_role(): void
    {
        $agency = Agency::factory()->create();
        $user = User::factory()->memberOf($agency, AgencyRole::Admin)->create();

        Route::middleware(['web', 'auth'])->get('/_test/current-agency', fn (CurrentAgency $current) => [
            'id' => $current->id(),
            'role' => $current->role()?->value,
        ]);

        $this->actingAs($user)->get('/_test/current-agency')->assertExactJson(['id' => $agency->id, 'role' => 'admin']);
    }

    public function test_member_of_two_agencies_can_switch_between_them(): void
    {
        [$north, $south] = Agency::factory()->count(2)->create();
        $user = User::factory()->memberOf($north, AgencyRole::Principal)->memberOf($south, AgencyRole::Agent)->create();

        Route::middleware(['web', 'auth'])->get('/_test/current-agency', fn (CurrentAgency $current) => [
            'id' => $current->id(),
            'role' => $current->role()?->value,
        ]);

        $this->actingAs($user)->get('/_test/current-agency')->assertJson(['id' => $north->id, 'role' => 'principal']);

        $this->actingAs($user)->post("/agencies/{$south->id}/switch")->assertRedirect();
        $this->assertSame($south->id, session(SetCurrentAgency::SESSION_KEY));

        $this->actingAs($user)->get('/_test/current-agency')->assertJson(['id' => $south->id, 'role' => 'agent']);
    }

    public function test_cannot_switch_to_an_agency_you_do_not_belong_to(): void
    {
        $other = Agency::factory()->create();

        $this->actingAs(User::factory()->create())->post("/agencies/{$other->id}/switch")->assertForbidden();
    }

    public function test_agency_role_middleware_enforces_roles(): void
    {
        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();

        Route::middleware(['web', 'auth', 'agency.role:principal,admin'])->get('/_test/team', fn () => 'ok');
        Route::middleware(['web', 'auth', 'agency.role'])->get('/_test/any-member', fn () => 'ok');

        $this->actingAs($agent)->get('/_test/team')->assertForbidden();
        $this->actingAs($principal)->get('/_test/team')->assertOk();
        $this->actingAs($agent)->get('/_test/any-member')->assertOk();
        $this->actingAs(User::factory()->create())->get('/_test/any-member')->assertForbidden();
    }

    public function test_suspended_agencies_are_not_used_as_the_current_agency(): void
    {
        $agency = Agency::factory()->create(['status' => 'suspended']);
        $user = User::factory()->memberOf($agency, AgencyRole::Principal)->create();

        Route::middleware(['web', 'auth'])->get('/_test/current-agency', fn (CurrentAgency $current) => ['id' => $current->id()]);

        $this->actingAs($user)->get('/_test/current-agency')->assertExactJson(['id' => null]);
    }

    public function test_roles_have_the_right_permissions(): void
    {
        $this->assertTrue(AgencyRole::Principal->canManageBilling());
        $this->assertFalse(AgencyRole::Admin->canManageBilling());
        $this->assertTrue(AgencyRole::Admin->canManageTeam());
        $this->assertFalse(AgencyRole::Agent->canManageTeam());
        $this->assertTrue(AgencyRole::Agent->canSell());
        $this->assertFalse(AgencyRole::Assistant->canSell());
    }
}
