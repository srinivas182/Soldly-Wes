<?php

namespace App\Domain\Identity\Devices;

use App\Domain\Identity\Notifications\NewDeviceSignIn;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Security\SecurityAlerts;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * The devices each account is signed in on (Sprint 62.2).
 *
 * Every browser gets a private, random device cookie. Its sha256 is stored with the account, never the
 * cookie itself. Signing a device out works with any session store: the next request from it checks
 * the device and the account's "signed out everywhere" time and ends the session.
 */
class Devices
{
    public const COOKIE = 'soldly_device';

    public const SESSION_DEVICE = 'device.id';

    public const SESSION_SIGNED_IN_AT = 'device.signed_in_at';

    public const TRUST_DAYS = 30;

    public const SECURE_LINK_DAYS = 7;

    /** Last-used times are written at most this often, so requests stay cheap. */
    private const TOUCH_EVERY_MINUTES = 5;

    public function __construct(private readonly AuditLogger $audit, private readonly SecurityAlerts $alerts) {}

    /**
     * Records a sign-in: finds or adds the device, notes it in the session, and emails the person
     * when it is a device the account hasn't used before.
     */
    public function signedIn(User $user, Request $request): UserDevice
    {
        $hash = hash('sha256', $this->token($request));
        $device = UserDevice::query()->where('user_id', $user->id)->where('token_hash', $hash)->first();
        $known = UserDevice::query()->where('user_id', $user->id)->exists();
        $agent = UserAgent::describe($request->userAgent());

        $isNew = $device === null;
        $device ??= new UserDevice(['user_id' => $user->id, 'token_hash' => $hash]);
        $device->forceFill([
            'browser' => $agent['browser'],
            'platform' => $agent['platform'],
            'ip_address' => $request->ip(),
            'last_used_at' => now(),
            'revoked_at' => null, // signing in again on a signed-out device brings it back
        ])->save();

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_DEVICE, $device->id);
            $request->session()->put(self::SESSION_SIGNED_IN_AT, now()->getTimestamp());
        }

        if ($isNew && $known) {
            $this->audit->log('auth.new_device', $user, [], ['device' => $device->label(), 'ip' => $device->ip_address], $user);
            if (self::mayEmail($user)) {
                $user->notify(new NewDeviceSignIn($device, $this->secureLink($device)));
            }
            if ($user->isPlatformStaff()) {
                $this->alerts->raise('staff_new_device', "An HQ account ({$user->email}) signed in on a new device: {$device->label()}, IP {$device->ip_address}.", "staff_new_device:{$user->id}:{$device->id}");
            }
        }

        return $device;
    }

    /** The device this request comes from, if the account has used it. */
    public function current(User $user, Request $request): ?UserDevice
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION_DEVICE) : null;
        if (is_int($id)) {
            return UserDevice::query()->where('user_id', $user->id)->whereKey($id)->first();
        }
        $cookie = $request->cookie(self::COOKIE);

        return is_string($cookie) && $cookie !== ''
            ? UserDevice::query()->where('user_id', $user->id)->where('token_hash', hash('sha256', $cookie))->first()
            : null;
    }

    /** Whether two-step login can be skipped on this device (never for HQ staff). */
    public function trusted(User $user, Request $request): bool
    {
        if ($user->isPlatformStaff()) {
            return false;
        }

        return $this->current($user, $request)?->isTrusted() ?? false;
    }

    public function trust(User $user, Request $request): void
    {
        if ($user->isPlatformStaff()) {
            return;
        }
        $device = $this->current($user, $request);
        if ($device !== null) {
            $device->forceFill(['trusted_until' => now()->addDays(self::TRUST_DAYS)])->save();
            $this->audit->log('auth.device_trusted', $user, [], ['device' => $device->label()], $user);
        }
    }

    public function stopTrusting(UserDevice $device): void
    {
        $device->forceFill(['trusted_until' => null])->save();
    }

    public function clearTrust(User $user): void
    {
        UserDevice::query()->where('user_id', $user->id)->whereNotNull('trusted_until')->update(['trusted_until' => null]);
    }

    /** Signs one device out; it is asked to sign in again on its next request. */
    public function signOut(UserDevice $device): void
    {
        $device->forceFill(['revoked_at' => now(), 'trusted_until' => null])->save();
        $this->audit->log('auth.device_signed_out', $device->user, [], ['device' => $device->label()]);
    }

    /** Signs out every device except this one (after the password is confirmed or changed). */
    public function signOutOthers(User $user, Request $request): int
    {
        $currentId = $this->current($user, $request)?->id;
        $count = UserDevice::query()->where('user_id', $user->id)->whereNull('revoked_at')
            ->when($currentId !== null, fn ($q) => $q->whereKeyNot($currentId))
            ->update(['revoked_at' => now(), 'trusted_until' => null]);

        $this->endOlderSessions($user);
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_SIGNED_IN_AT, now()->getTimestamp() + 1); // this session stays
        }
        $this->audit->log('auth.signed_out_others', $user, [], ['devices' => $count], $user);

        return $count;
    }

    /** Signs out every device, this one included, and stops trusting them all. */
    public function signOutEverywhere(User $user): void
    {
        UserDevice::query()->where('user_id', $user->id)->update(['revoked_at' => now(), 'trusted_until' => null]);
        $this->endOlderSessions($user);
    }

    /**
     * Whether this signed-in session has been ended from somewhere else. Notes the sign-in time on
     * sessions that began before Sprint 62.2, and keeps the device's last-used time fresh.
     */
    public function ended(User $user, Request $request): bool
    {
        $session = $request->session();
        $signedInAt = $session->get(self::SESSION_SIGNED_IN_AT);
        if (! is_int($signedInAt)) {
            $session->put(self::SESSION_SIGNED_IN_AT, now()->getTimestamp());

            return false;
        }

        $everywhere = $user->signed_out_everywhere_at;
        if ($everywhere !== null && $signedInAt < $everywhere->getTimestamp()) {
            return true;
        }

        $id = $session->get(self::SESSION_DEVICE);
        if (! is_int($id)) {
            return false;
        }
        $device = UserDevice::query()->whereKey($id)->first(['id', 'user_id', 'revoked_at', 'last_used_at', 'ip_address']);
        if ($device === null || $device->user_id !== $user->id) {
            return false;
        }
        if ($device->revoked_at !== null && $device->revoked_at->getTimestamp() >= $signedInAt) {
            return true;
        }
        if ($device->last_used_at === null || $device->last_used_at->lt(now()->subMinutes(self::TOUCH_EVERY_MINUTES))) {
            $device->forceFill(['last_used_at' => now(), 'ip_address' => $request->ip()])->saveQuietly();
        }

        return false;
    }

    /** The signed "This wasn't me" link in the new-device email. */
    public function secureLink(UserDevice $device): string
    {
        return URL::temporarySignedRoute('account.secure', now()->addDays(self::SECURE_LINK_DAYS), ['device' => $device->id]);
    }

    /** Addresses on the reserved .test domain (demo accounts) are never emailed. */
    public static function mayEmail(User $user): bool
    {
        return ! str_ends_with(strtolower($user->email), '.test');
    }

    private function endOlderSessions(User $user): void
    {
        $user->forceFill([
            'signed_out_everywhere_at' => Carbon::now(),
            'remember_token' => Str::random(60), // "remember me" cookies stop working too
        ])->saveQuietly();
    }

    /** The private device cookie: read it, or make one and send it back with this response. */
    private function token(Request $request): string
    {
        $token = $request->cookie(self::COOKIE);
        if (is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1) {
            return $token;
        }
        $token = Str::random(40);
        $request->cookies->set(self::COOKIE, $token);
        Cookie::queue(Cookie::make(self::COOKIE, $token, 60 * 24 * 730, '/', null, null, true, false, 'lax'));

        return $token;
    }
}
