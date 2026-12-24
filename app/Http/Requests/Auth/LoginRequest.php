<?php

namespace App\Http\Requests\Auth;

use App\Domain\Identity\Devices\Devices;
use App\Domain\Identity\TwoFactor\TestTwoFactorCode;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /** Session key holding the user waiting for their two-step login code. */
    public const SESSION_USER = 'login.two_factor_user_id';

    /** Session key holding the "remember me" choice until two-step login is complete. */
    public const SESSION_REMEMBER = 'login.two_factor_remember';

    /**
     * Check the email and password, then either sign in or start the two-step login challenge.
     *
     * @return bool True when the user still has to enter a two-step login code.
     *
     * @throws ValidationException
     */
    public function authenticate(): bool
    {
        $this->ensureIsNotRateLimited();

        $credentials = $this->only('email', 'password');
        $guard = Auth::guard('web');

        if (! $guard->validate($credentials)) {
            RateLimiter::hit($this->throttleKey());
            event(new Failed('web', $guard->getLastAttempted(), $credentials));

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        $user = $guard->getLastAttempted();

        if (! $user instanceof User) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        // Sprint 62.2: a device trusted at the two-step step skips the code for 30 days (never HQ staff).
        if (TestTwoFactorCode::required($user) && ! app(Devices::class)->trusted($user, $this)) {
            $this->session()->put(self::SESSION_USER, $user->id);
            $this->session()->put(self::SESSION_REMEMBER, $this->boolean('remember'));

            return true;
        }

        Auth::login($user, $this->boolean('remember'));

        return false;
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
