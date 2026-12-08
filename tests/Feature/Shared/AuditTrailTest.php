<?php

namespace Tests\Feature\Shared;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Audit\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_in_is_recorded(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $log = AuditLog::query()->where('event', 'auth.login')->first();
        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->user_id);
        $this->assertNotNull($log->ip_address);
    }

    public function test_failed_sign_in_is_recorded_with_the_email_but_not_the_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);

        $log = AuditLog::query()->where('event', 'auth.failed')->first();
        $this->assertNotNull($log);
        $this->assertSame(['email' => $user->email], $log->new_values);
        $this->assertStringNotContainsString('wrong-password', (string) json_encode($log->toArray()));
    }

    public function test_record_changes_keep_before_and_after_values(): void
    {
        $agency = Agency::factory()->create(['name' => 'Old Name']);

        $agency->update(['name' => 'New Name']);

        $log = AuditLog::query()->where('event', 'agency.updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame(['name' => 'Old Name'], $log->old_values);
        $this->assertSame(['name' => 'New Name'], $log->new_values);
        $this->assertSame($agency->id, $log->agency_id);
    }

    public function test_secrets_are_redacted(): void
    {
        $user = User::factory()->create();

        $user->update(['password' => 'a-brand-new-password']);

        $log = AuditLog::query()->where('event', 'user.updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame(['password' => '[redacted]'], $log->new_values);
    }

    public function test_sign_in_timestamp_changes_are_not_logged_as_record_updates(): void
    {
        $user = User::factory()->create();
        $before = AuditLog::query()->where('event', 'user.updated')->count();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertSame($before, AuditLog::query()->where('event', 'user.updated')->count());
    }
}
