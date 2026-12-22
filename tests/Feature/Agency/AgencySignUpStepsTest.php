<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Onboarding\AgencySignUp;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 51.6 (owner 21 Dec 2026): fees, web address, website and a welcome page at sign-up. */
class AgencySignUpStepsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'soldsolo.test']);
        $this->seed(AgencyPlanSeeder::class);
        $this->artisan('migrate:refresh', ['--path' => 'database/migrations/2027_05_29_000100_refresh_builtin_site_templates_ten.php', '--force' => true]);
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'plan' => 'pro', 'interval' => 'month', 'agents' => 3, 'agency_name' => 'Harbour Realty', 'slug' => 'harbour-homes', 'template' => 'coastal',
            'abn' => '51 824 753 556', 'legal_name' => 'Harbour Realty Pty Ltd', 'gst_registered' => true, 'licence_number' => 'abc-12345', 'licence_state' => 'NSW',
            'phone' => '02 9000 1234', 'terms' => true, 'name' => 'Pat Principal', 'email' => 'pat@harbour.test', 'password' => 'a-long-Passw0rd!',
            'password_confirmation' => 'a-long-Passw0rd!', 'email_code' => '123456', ...$overrides,
        ];
    }

    public function test_the_page_offers_the_ten_designs_and_the_address_base(): void
    {
        $this->get('http://localhost/agencies/join')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('addressBase', 'soldsolo.test')
            ->has('templates', 10)
            ->where('templates.0.key', 'classic')
            ->where('templates.0.image', '/images/site-templates/previews/classic.jpg')
            ->where('templates.0.plans', ['starter', 'pro', 'network']));
    }

    public function test_the_web_address_is_checked_live(): void
    {
        $this->getJson('http://localhost/agencies/address?slug=Harbour%20Homes%21')->assertOk()
            ->assertJson(['slug' => 'harbour-homes', 'available' => true, 'reason' => null]);
        $this->getJson('http://localhost/agencies/address?slug=admin')->assertJson(['available' => false, 'reason' => 'That one is kept for SoldSolo.']);
        $this->getJson('http://localhost/agencies/address?slug=ab')->assertJson(['available' => false, 'reason' => 'Use at least 3 letters or numbers.']);

        // Taken by an agency or a storefront (checked directly: with a storefront, this test host answers as it).
        Agency::factory()->create(['slug' => 'northbank']);
        $this->assertSame(['slug' => 'northbank', 'available' => false, 'reason' => 'Another agency has it.', 'suggestion' => 'northbank-2'], app(AgencySignUp::class)->check('northbank', 'Northbank'));
        Storefront::query()->create(['agency_id' => Agency::factory()->create(['slug' => 'other'])->id, 'name' => 'Bayside', 'slug' => 'bayside']);
        $this->assertFalse(app(AgencySignUp::class)->check('bayside')['available']);
        $this->assertFalse(app(AgencySignUp::class)->available('bayside'));
        $this->assertTrue(app(AgencySignUp::class)->available('bayside-homes'));
    }

    public function test_signing_up_uses_the_address_and_puts_the_chosen_website_live_then_welcomes_them(): void
    {
        $this->post('http://localhost/agencies/join', $this->form())->assertRedirect(route('agencies.join.thanks'));

        $storefront = Storefront::query()->where('slug', 'harbour-homes')->sole();
        $this->assertSame('harbour-homes', $storefront->agency?->slug);
        $home = SitePage::query()->where('site', SiteBuilder::forStorefront($storefront))->where('slug', '')->sole();
        $this->assertSame('coastal', $home->published['look'] ?? null, 'The picked design is live.');
        $this->assertStringContainsString('Harbour Realty', (string) json_encode($home->published));
        $this->assertSame('coastal', $storefront->look());

        $this->get('http://localhost/agency/welcome')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('areas/agency/welcome')
            ->where('agency', 'Harbour Realty')
            ->where('url', fn (string $url) => str_contains($url, 'harbour-homes.soldsolo.test'))
            ->where('website', true)
            ->where('plan', 'Pro')
            ->where('agents', 3)
            ->where('emailConfirmed', true) // confirmed by the code at sign-up (Sprint 53.2)
            ->where('email', 'pat@harbour.test')
            ->where('trialEnds', fn (?string $d) => $d !== null && $d !== ''));
    }

    public function test_a_taken_address_is_refused_and_no_address_or_template_still_works(): void
    {
        Agency::factory()->create(['slug' => 'harbour-homes']);
        $this->post('http://localhost/agencies/join', $this->form())->assertSessionHasErrors(['slug' => 'Another agency has it.']);
        $this->assertGuest();

        $this->post('http://localhost/agencies/join', $this->form(['slug' => null, 'template' => null, 'email' => 'lee@harbour.test']))->assertRedirect(route('agencies.join.thanks'));
        $storefront = Storefront::query()->where('slug', 'harbour-realty')->sole(); // made from the name, as before
        $this->assertFalse(SitePage::query()->where('site', SiteBuilder::forStorefront($storefront))->exists(), 'The standard site, until they pick a design.');
        $this->assertNotNull(User::query()->where('email', 'lee@harbour.test')->first());
    }

    /** Sprint 51.11: every design opens as a full page before signing up, with the typed name, to choose from there. */
    public function test_each_design_opens_as_a_full_page_preview_with_the_agency_name(): void
    {
        $this->get('http://localhost/agencies/join/designs/prestige?name=Parul%20Realty')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('site/page')
                ->where('design', ['key' => 'prestige', 'name' => 'Prestige', 'agency' => 'Parul Realty'])
                ->where('page.look', 'prestige')
                ->where('preview', true)
                ->where('page.sections', fn ($sections) => str_contains((string) json_encode($sections), 'Parul Realty')
                    && ! str_contains((string) json_encode($sections), '{agency}')));
        $this->get('http://localhost/agencies/join/designs/nope')->assertNotFound();
        $this->get('http://localhost/agencies/join?design=urban')->assertInertia(fn (AssertableInertia $p) => $p->where('selectedTemplate', 'urban'));
    }

    /** Sprint 53.6: who pays for the agents is chosen at sign-up; "each agent pays" needs no agent count. */
    public function test_the_agency_chooses_at_sign_up_that_each_agent_pays_their_own(): void
    {
        $this->post('http://localhost/agencies/join', $this->form(['agents_pay' => 'agent', 'agents' => null]))->assertRedirect(route('agencies.join.thanks'));
        $agency = Agency::query()->where('name', 'Harbour Realty')->firstOrFail();
        $this->assertSame('agent', $agency->agents_pay);

        $this->post('http://localhost/agencies/join', $this->form(['agents_pay' => 'everyone', 'email' => 'other@harbour.test', 'slug' => 'other-harbour']))->assertSessionHasErrors('agents_pay');
    }
}
