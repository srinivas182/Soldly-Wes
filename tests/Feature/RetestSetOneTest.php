<?php

namespace Tests\Feature;

use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 70.7: fixes from the MCS QA retest of 30 Dec 2026 (set 1, private seller story). */
class RetestSetOneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Storefront::query()->create(['is_house' => true, 'name' => 'Soldly Homes', 'slug' => 'home']);
    }

    private function signUp(string $audience, string $email): User
    {
        $this->post('http://homes.soldly.test/register', [
            'name' => 'Priya Test', 'email' => $email, 'password' => 'Secret-pass-2026!', 'password_confirmation' => 'Secret-pass-2026!',
            'collection_notice' => '1', 'audience' => $audience,
        ])->assertRedirect();
        auth()->logout();

        return User::query()->where('email', $email)->firstOrFail();
    }

    public function test_a_seller_who_signs_up_before_listing_lands_on_my_sale_not_the_buyer_area(): void
    {
        $seller = $this->signUp('seller', 'priya.seller@example.com');
        $this->assertSame('seller', $seller->signed_up_as);
        $this->assertSame(Area::Seller, app(AreaResolver::class)->home($seller));
    }

    public function test_a_buyer_still_lands_in_the_buyer_area(): void
    {
        $buyer = $this->signUp('buyer', 'priya.buyer@example.com');
        $this->assertSame('buyer', $buyer->signed_up_as);
        $this->assertSame(Area::Buyer, app(AreaResolver::class)->home($buyer));
    }

    public function test_someone_who_came_to_buy_a_package_still_goes_back_to_it(): void
    {
        $this->withSession(['url.intended' => 'http://127.0.0.1/packages/buy?package=plus'])
            ->post('http://homes.soldly.test/register', [
                'name' => 'Priya Test', 'email' => 'priya.plus@example.com', 'password' => 'Secret-pass-2026!', 'password_confirmation' => 'Secret-pass-2026!',
                'collection_notice' => '1', 'audience' => 'seller',
            ])->assertRedirect('http://127.0.0.1/packages/buy?package=plus');
    }
}
