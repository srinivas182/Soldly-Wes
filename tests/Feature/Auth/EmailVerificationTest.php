<?php

namespace Tests\Feature\Auth;

use App\Domain\Identity\AccountEmails;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered()
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified()
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
            absolute: false,
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
        $response->assertSessionHas('status', 'Thanks, your email is confirmed.'); // QA round 4: a clear message
    }

    /** QA round 4: a link opened while signed in as someone else says so, instead of a bare 403. */
    public function test_a_link_for_another_account_says_so()
    {
        $owner = User::factory()->unverified()->create();
        $someoneElse = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $owner->id, 'hash' => sha1($owner->email)], absolute: false);

        $this->actingAs($someoneElse)->get($url)
            ->assertRedirect(route('dashboard', absolute: false))
            ->assertSessionHas('error', 'That confirmation link is for a different account. Sign out, then open the link again.');
        $this->assertFalse($owner->fresh()->hasVerifiedEmail());
    }

    public function test_email_is_not_verified_with_invalid_hash()
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')],
            absolute: false,
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    /** Sprint 48.28 (Parul, J2-02): the link from the email works, even after signing in on another SoldSolo address. */
    public function test_the_emailed_link_works_on_any_host_and_continues_where_they_were_going(): void
    {
        $user = User::factory()->unverified()->create();
        $this->withSession(['url.intended' => 'https://soldsolo.test/packages/buy?package=essentials']);
        $this->get('/'); // a request, so the session is there when the link is made
        session(['url.intended' => 'https://soldsolo.test/packages/buy?package=essentials']);
        $url = AccountEmails::verifyUrl($user);
        $this->assertStringContainsString('next=', $url);

        $path = (string) parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
        $this->actingAs($user)->get(str_replace('http://', 'https://', (string) config('app.url')).$path)->assertRedirect('/packages/buy?package=essentials');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_an_expired_link_offers_a_new_one_instead_of_an_error(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false);

        $this->actingAs($user)->get($url)->assertRedirect(route('verification.notice'))->assertSessionHas('status', 'verification-link-expired');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_the_next_path_never_leaves_the_site(): void
    {
        foreach (['https://evil.test//evil.test/x', '//evil.test', 'javascript:alert(1)', '/verify-email/1/x'] as $bad) {
            $this->assertNull(AccountEmails::nextPath($bad), $bad);
        }
        $this->assertSame('/packages/buy?package=plus', AccountEmails::nextPath('https://soldsolo.test/packages/buy?package=plus'));
    }

    public function test_the_email_says_the_link_lasts_24_hours(): void
    {
        $user = User::factory()->unverified()->create();
        $mail = AccountEmails::verify($user, 'https://soldsolo.test/x');
        $this->assertContains('The button works for 24 hours.', $mail->outroLines);
    }

    /** Sprint 48.28 (Parul, J9-01): "Start with Essentials" as a newcomer ends on buying the package, not the buyer dashboard. */
    public function test_a_newcomer_buying_a_package_lands_back_on_it_after_confirming(): void
    {
        config(['soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        $this->seed(SellerPackageSeeder::class);
        $this->get('/packages/buy?package=essentials')->assertRedirect(route('login'));
        $this->post('/register', ['name' => 'Daniel Brooks', 'email' => 'daniel@seller.soldly.test', 'password' => 'Coastal-2026!x', 'password_confirmation' => 'Coastal-2026!x'])
            ->assertRedirect('/packages/buy?package=essentials'); // which asks them to confirm their email first
        $user = User::query()->where('email', 'daniel@seller.soldly.test')->firstOrFail();

        // The email as it was actually sent, during sign-up.
        $sent = collect(app('mailer')->getSymfonyTransport()->messages())->last();
        $this->assertNotNull($sent);
        preg_match('#https?://[^"\s]+/verify-email/[^"\s]+#', html_entity_decode((string) $sent->getOriginalMessage()->getHtmlBody()), $m);
        $link = $m[0] ?? null;
        $this->assertStringContainsString('next=', (string) $link);

        // Opened later in another browser: sign in first, then the link carries on to the package.
        auth()->logout();
        $this->flushSession();
        $this->actingAs($user)->get((string) $link)->assertRedirect('/packages/buy?package=essentials');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }
}
