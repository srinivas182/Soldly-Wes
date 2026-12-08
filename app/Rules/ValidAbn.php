<?php

namespace App\Rules;

use App\Domain\Agency\Onboarding\AbnLookup;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** An 11-digit Australian Business Number that passes the check-digit test. */
class ValidAbn implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || AbnLookup::normalise($value) === null) {
            $fail('Please enter a valid 11-digit ABN.');
        }
    }
}
