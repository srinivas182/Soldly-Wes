<?php

namespace Tests\Feature\Demo;

use App\Domain\Demo\Demo;
use App\Domain\Demo\Models\DemoMessage;
use App\Models\User;
use App\Providers\DemoServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Sprint 53.1 (owner, 22 Dec 2026): real emails while testing, with everything else still captured. */
class DemoRealEmailTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string|false> the values before this test, put back afterwards (other tests rely on them) */
    private array $before = [];

    protected function setUp(): void
    {
        foreach (['SOLDLY_DEMO' => 'true', 'SOLDLY_DEMO_REAL_EMAIL' => 'true', 'MAIL_MAILER' => 'array'] as $k => $v) {
            $this->before[$k] = getenv($k);
            putenv("{$k}={$v}");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }
        parent::setUp();
        // Under parallel CI an earlier test in the same worker can leave the environment read differently,
        // so switch demo mode on here as well rather than relying on the environment alone.
        if (config('mail.default') !== 'demo') {
            config(['soldly.demo.enabled' => true, 'soldly.demo.real_email' => true, 'mail.default' => 'array']);
            $this->app->register(DemoServiceProvider::class, true);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->before as $k => $v) {
            if ($v === false) {
                putenv($k);
                unset($_ENV[$k], $_SERVER[$k]);
            } else {
                putenv("{$k}={$v}");
                $_ENV[$k] = $_SERVER[$k] = $v;
            }
        }
        parent::tearDown();
    }

    public function test_real_addresses_get_the_email_and_made_up_ones_are_only_captured(): void
    {
        $this->assertSame('demo', config('mail.default'));
        Mail::raw('Your code is 482913', fn (Message $m) => $m->to('srini@rightally.io')->subject('Your sign-up code'));
        Mail::raw('Hello Jess', fn (Message $m) => $m->to('jess@northbank.soldly.test')->subject('Demo only'));

        $sent = Mail::mailer('array')->getSymfonyTransport();
        $this->assertSame(['Your sign-up code'], collect($sent->messages())->map(fn ($m) => $m->getOriginalMessage()->getSubject())->all());

        // Both are still in "Messages sent", marked when they went out.
        $this->assertSame([true, false], DemoMessage::query()->orderBy('id')->get()->map(fn (DemoMessage $m) => $m->payload['sent'])->all());
        $this->assertTrue(Demo::mayReach('POST', 'api.brevo.com'));
        $this->assertFalse(Demo::mayReach('POST', 'api.twilio.com'));
    }

    /** Sprint 54.2 (owner, 23 Dec 2026): the test email can go to any inbox and says whether it went out for real. */
    public function test_the_integrations_test_email_goes_to_the_inbox_entered_and_says_it_was_sent_for_real(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create(['email' => 'admin@soldsolo.com.au']);
        $session = fn () => $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        $session()->post('/admin/integrations/email/test', ['to' => 'srini@rightally.io'])->assertSessionHas('status', fn (string $s) => str_contains($s, 'sent a test email for real to srini@rightally.io'));
        $this->assertSame(['srini@rightally.io'], collect(Mail::mailer('array')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress())->all());

        $session()->post('/admin/integrations/email/test', ['to' => 'jess@northbank.soldly.test'])->assertSessionHas('status', fn (string $s) => str_contains($s, 'made-up address'));
        $session()->post('/admin/integrations/email/test', ['to' => 'not an email'])->assertSessionHasErrors('to');
    }

    /** Sprint 54.3 (23 Dec 2026): the Admin setting applies at once, and the server's MAIL_MAILER=demo can't hide the chosen mailer. */
    public function test_sending_for_real_follows_the_admin_setting_at_once(): void
    {
        config(['soldly.demo.real_email' => false]);
        Mail::raw('Kept only', fn (Message $m) => $m->to('srini@rightally.io')->subject('Kept'));
        config(['soldly.demo.real_email' => true]);
        Mail::raw('Sent', fn (Message $m) => $m->to('srini@rightally.io')->subject('Sent'));

        $subjects = collect(Mail::mailer('array')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage()->getSubject())->all();
        $this->assertSame(['Sent'], $subjects);
        $this->assertSame([false, true], DemoMessage::query()->orderBy('id')->get()->map(fn (DemoMessage $m) => $m->payload['sent'])->all());

        config(['soldly.demo.mailer' => 'demo']);
        $this->assertNull(Demo::realMailer());
        config(['soldly.demo.mailer' => 'brevo']);
        $this->assertSame('brevo', Demo::realMailer());
    }
}
