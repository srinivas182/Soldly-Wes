<?php

namespace App\Http\Requests\Settings;

use App\Domain\Contact\Phone;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()?->id),
            ],

            // Optional. An Australian number, so buyers can reach the seller through a private line (Sprint 26.2).
            'phone' => [
                'nullable',
                'string',
                'max:32',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $e164 = Phone::normalise(is_string($value) ? $value : null);
                    if ($e164 === null || preg_match('/^\+61[2-478]\d{8}$/', $e164) !== 1) {
                        $fail('Enter an Australian phone number, like 0412 345 678.');
                    }
                },
            ],
        ];
    }
}
