<?php

namespace App\Rules;

use App\Domain\Shared\Security\Turnstile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates the Cloudflare Turnstile token sent with a public form.
 */
class HumanVerified implements ValidationRule
{
    /** Run even when the token is missing, so a form without it is rejected. */
    public bool $implicit = true;

    public function __construct(private readonly ?string $ip = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! app(Turnstile::class)->verify(is_string($value) ? $value : null, $this->ip)) {
            $fail('Please confirm you are not a robot and try again.');
        }
    }
}
