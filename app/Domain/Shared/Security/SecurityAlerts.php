<?php

namespace App\Domain\Shared\Security;

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Security\Notifications\SecurityAlertNotification;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells HQ about attacks as they happen (Sprint 62.2): every alert is in the audit log, and super
 * admins are emailed at most once an hour for the same alert.
 */
class SecurityAlerts
{
    /** Failed sign-ins to one account in the window before HQ is told. */
    public const FAILED_PER_ACCOUNT = 10;

    /** Failed sign-ins from one IP address in the window before HQ is told. */
    public const FAILED_PER_IP = 25;

    public const WINDOW_MINUTES = 15;

    public const EMAIL_EVERY_MINUTES = 60;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  string  $kind  failed_logins, lockout, upload_blocked, account_secured, staff_new_device
     * @param  string  $throttleKey  alerts with the same key are emailed once an hour
     */
    public function raise(string $kind, string $summary, string $throttleKey): void
    {
        $this->audit->log("security.alert.{$kind}", null, [], ['summary' => $summary]);
        Log::warning("Security alert: {$summary}", ['kind' => $kind]);

        if (! Cache::add('security-alert:'.sha1($throttleKey), true, now()->addMinutes(self::EMAIL_EVERY_MINUTES))) {
            return;
        }

        try {
            $admins = User::query()->where('platform_role', PlatformRole::SuperAdmin->value)->get();
            Notification::send($admins, new SecurityAlertNotification($kind, $summary));
        } catch (Throwable $e) {
            report($e); // an alert email must never break a sign-in or an upload
        }
    }

    /** Counts a failed sign-in and raises an alert when one account or one IP passes the limit. */
    public function failedSignIn(?string $email, ?string $ip): void
    {
        $email = $email === null ? null : strtolower(trim($email));
        if ($email !== null && $email !== '' && $this->count('email:'.sha1($email)) === self::FAILED_PER_ACCOUNT) {
            $this->raise('failed_logins', self::FAILED_PER_ACCOUNT.' failed sign-ins to '.$email.' in '.self::WINDOW_MINUTES." minutes (last from IP {$ip}).", "failed:email:{$email}");
        }
        if ($ip !== null && $this->count("ip:{$ip}") === self::FAILED_PER_IP) {
            $this->raise('failed_logins', self::FAILED_PER_IP.' failed sign-ins from IP '.$ip.' in '.self::WINDOW_MINUTES.' minutes.', "failed:ip:{$ip}");
        }
    }

    private function count(string $key): int
    {
        $key = "security-failed:{$key}";
        Cache::add($key, 0, now()->addMinutes(self::WINDOW_MINUTES));

        return (int) Cache::increment($key);
    }
}
