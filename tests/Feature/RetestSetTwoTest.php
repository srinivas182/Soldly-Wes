<?php

namespace Tests\Feature;

use App\Domain\Contact\Models\Contact;
use App\Domain\Dashboard\MenuCounts;
use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 70.10: fixes from the QA retest of 30 Dec 2026 (set 2, and Akshay's notes). */
class RetestSetTwoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test']);
        Storefront::query()->create(['is_house' => true, 'name' => 'Soldly Homes', 'slug' => 'home']);
    }

    public function test_the_sellers_view_the_listing_page_link_opens_on_soldly_homes_not_the_main_site(): void
    {
        $kim = User::factory()->create(['signed_up_as' => 'seller']);
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $kim->id, 'status' => ListingStatus::Active]);

        $this->actingAs($kim)->get('/seller')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('listings.0.url', fn ($url) => str_starts_with((string) $url, 'http://homes.soldly.test/property/') && str_ends_with((string) $url, $listing->public_id)));
    }

    public function test_someone_who_chooses_a_package_on_pricing_and_signs_up_on_the_main_site_lands_on_my_sale(): void
    {
        config(['soldly.domains.platform' => 'localhost']);
        $this->withSession(['url.intended' => 'http://localhost/packages/buy?package=plus'])
            ->post('/register', ['name' => 'Priya Test', 'email' => 'priya.plus@example.com', 'password' => 'Secret-pass-2026!', 'password_confirmation' => 'Secret-pass-2026!'])
            ->assertRedirect('http://localhost/packages/buy?package=plus');
        $user = User::query()->where('email', 'priya.plus@example.com')->firstOrFail();
        $this->assertSame('seller', $user->signed_up_as);
        $this->assertSame(Area::Seller, app(AreaResolver::class)->home($user));
    }

    public function test_the_demo_test_code_confirms_a_mobile_on_the_demo_site_only(): void
    {
        $verify = app(MobileVerification::class);
        config(['soldly.demo.enabled' => true, 'soldly.demo.test_two_factor_code' => '123456']);
        $verify->send('0412 345 678', 'buyer@example.test');
        $this->assertTrue($verify->check('0412 345 678', '123456'));

        config(['soldly.demo.enabled' => false]);
        $verify->send('0412 345 678', 'buyer@example.test');
        $this->assertFalse($verify->check('0412 345 678', '123456'));
    }

    public function test_the_demo_code_works_even_before_a_code_was_asked_for_on_the_demo_site_only(): void
    {
        // Retest 31 Dec 2026 (Sprint 70.12): the page shows 123456 up front, so testers type it before "Text me a code".
        $verify = app(MobileVerification::class);
        config(['soldly.demo.enabled' => true, 'soldly.demo.test_two_factor_code' => '123456']);
        $this->assertTrue($verify->check('0412 345 678', '123456'));
        $this->assertFalse($verify->check('0412 345 678', '654321'));

        config(['soldly.demo.enabled' => false]);
        $this->assertFalse($verify->check('0412 345 678', '123456'));
    }

    public function test_a_seller_sees_how_many_buyers_wait_for_a_reply_on_the_menu(): void
    {
        $kim = User::factory()->create(['signed_up_as' => 'seller']);
        $buyer = Contact::query()->withoutGlobalScopes()->create(['owner_user_id' => $kim->id, 'name' => 'Ann Buyer', 'email' => 'ann@buyer.test', 'kind' => 'buyer', 'source' => 'test']);
        Conversation::query()->create(['agency_id' => null, 'owner_user_id' => $kim->id, 'contact_id' => $buyer->id, 'subject' => 'Is it available?', 'status' => 'open',
            'reply_token' => str_repeat('k', 24), 'last_message_at' => now(), 'waiting_since' => now()->subHour()]);
        $this->assertSame(['inbox' => 1], app(MenuCounts::class)->for($kim, 'seller'));
        $this->actingAs($kim)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p->where('menuCounts.inbox', 1));
    }
}
