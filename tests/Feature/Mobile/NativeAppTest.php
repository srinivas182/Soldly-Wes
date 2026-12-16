<?php

namespace Tests\Feature\Mobile;

use App\Support\NativeApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 15B.1: pages know when they are inside the phone app. */
class NativeAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_is_recognised_by_its_user_agent_and_shared_with_pages(): void
    {
        $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 SoldlyApp/1';
        $android = 'Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36 SoldlyApp/1';
        $safari = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

        $this->assertSame('ios', NativeApp::platform(Request::create('/', server: ['HTTP_USER_AGENT' => $iphone])));
        $this->assertSame('android', NativeApp::platform(Request::create('/', server: ['HTTP_USER_AGENT' => $android])));
        $this->assertFalse(NativeApp::is(Request::create('/', server: ['HTTP_USER_AGENT' => $safari])));

        config(['inertia.ssr.enabled' => false]);
        $this->withHeader('User-Agent', $android)->get('/login')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('nativeApp', 'android'));
        $this->withHeader('User-Agent', $safari)->get('/login')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('nativeApp', null));
    }

    public function test_the_app_start_page_sends_guests_to_sign_in(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }
}
