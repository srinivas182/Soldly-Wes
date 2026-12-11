<?php

namespace Tests\Feature\Seller;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Identity\SignIn\EmailSignInLink;
use App\Domain\Identity\SignIn\LoginTokens;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Consent\Consent;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Models\User;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordlessSignInTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.platform' => 'localhost']);
        $this->seed(StorefrontSeeder::class);
    }

    public function test_sign_in_link_is_emailed_and_works_once(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'kate@example.test']);

        $this->post(self::HOUSE.'/login/link', ['email' => 'Kate@Example.test'])->assertSessionHas('status');

        $url = null;
        Notification::assertSentTo($user, EmailSignInLink::class, function (EmailSignInLink $n) use (&$url) {
            $url = $n->url;

            return str_starts_with($n->url, 'http://homes.soldly.test/login/token/') && $n->siteName === 'SoldSolo Homes';
        });

        $this->get($url)->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->refresh()->hasVerifiedEmail());

        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_unknown_emails_get_the_same_answer_and_no_email(): void
    {
        Notification::fake();

        $this->post(self::HOUSE.'/login/link', ['email' => 'nobody@example.test'])->assertSessionHas('status');
        Notification::assertNothingSent();
    }

    public function test_expired_and_made_up_tokens_do_not_sign_in(): void
    {
        $user = User::factory()->create();
        $token = app(LoginTokens::class)->issue($user, LoginTokens::EMAIL_LINK);
        $this->travel(16)->minutes();

        $this->get(self::HOUSE.'/login/token/'.$token)->assertRedirect(route('login'));
        $this->get(self::HOUSE.'/login/token/'.str_repeat('a', 64))->assertRedirect(route('login'));
        $this->get(self::HOUSE.'/login/token/short')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_two_step_login_still_applies_to_sign_in_links(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $token = app(LoginTokens::class)->issue($user, LoginTokens::EMAIL_LINK);

        $this->get(self::HOUSE.'/login/token/'.$token)->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    }

    public function test_google_is_hidden_until_configured(): void
    {
        $this->get(self::HOUSE.'/auth/google')->assertNotFound();
    }

    public function test_google_sign_up_creates_the_seller_and_hands_back_to_the_storefront(): void
    {
        config(['services.google.client_id' => 'cid', 'services.google.client_secret' => 'secret', 'valuation.address.driver' => 'suburbs', 'valuation.estimators' => ['suburb_median']]);
        $suburb = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC']);
        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:'.$suburb->id, 'property_type' => 'house']);
        $estimate = PriceEstimate::query()->sole();

        $redirect = $this->get(self::HOUSE.'/auth/google?estimate='.$estimate->public_id.'&marketing=1')->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', (string) $redirect);
        parse_str((string) parse_url((string) $redirect, PHP_URL_QUERY), $query);
        $this->assertSame('http://localhost/auth/google/callback', $query['redirect_uri']);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at']),
            'openidconnect.googleapis.com/*' => Http::response(['sub' => 'g-123', 'email' => 'Kate@Gmail.test', 'email_verified' => true, 'name' => 'Kate G']),
        ]);

        $handback = $this->get('http://localhost/auth/google/callback?state='.$query['state'].'&code=abc');
        $location = (string) $handback->headers->get('Location');
        $this->assertStringStartsWith('http://homes.soldly.test/login/token/', $location);

        $user = User::query()->where('email', 'kate@gmail.test')->sole();
        $this->assertSame('g-123', $user->google_id);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame(1, Listing::acrossAgencies()->where('seller_id', $user->id)->count());
        $this->assertEqualsCanonicalizing(['collection_notice', 'marketing'], Consent::query()->pluck('purpose')->all());

        $this->get($location)->assertRedirect('/seller');
        $this->assertAuthenticatedAs($user);

        // The state works once.
        auth()->logout();
        $this->get('http://localhost/auth/google/callback?state='.$query['state'].'&code=abc')->assertStatus(419);
    }

    public function test_google_requires_a_verified_email_and_the_callback_lives_on_the_platform(): void
    {
        config(['services.google.client_id' => 'cid', 'services.google.client_secret' => 'secret']);
        $redirect = (string) $this->get(self::HOUSE.'/auth/google')->headers->get('Location');
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $query);

        $this->get(self::HOUSE.'/auth/google/callback?state='.$query['state'].'&code=abc')->assertNotFound();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at']),
            'openidconnect.googleapis.com/*' => Http::response(['sub' => 'g-1', 'email' => 'x@example.test', 'email_verified' => false]),
        ]);
        $this->get('http://localhost/auth/google/callback?state='.$query['state'].'&code=abc')->assertRedirect('http://homes.soldly.test/login');
        $this->assertSame(0, User::query()->count());
    }
}
