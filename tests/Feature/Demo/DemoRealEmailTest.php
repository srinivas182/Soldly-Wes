<?php

namespace Tests\Feature\Demo;

use App\Domain\Demo\Demo;
use App\Domain\Demo\Models\DemoMessage;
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
}
