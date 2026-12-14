<?php

namespace App\Http\Requests\Public;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Public\Concerns\TrapsBots;
use Illuminate\Validation\Validator;

/**
 * Public affiliate sign-up.  [WP-60, AC-AFF-05]
 */
class AffiliateSignupRequest extends BaseFormRequest
{
    use TrapsBots;

    protected $redirectRoute = 'public.affiliate-program';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'signup_note' => ['required', 'string', 'max:1000'],
            ...$this->trapRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $this->checkTiming($validator, 'signup_note');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'website.prohibited' => $this->trapMessage(),
            'name.required' => 'Enter your name.',
            'email.required' => 'Enter your email address. Your sign-in link is sent there once you are approved.',
            'email.email' => 'Enter a complete email address, for example name@example.com.',
            'phone.required' => 'Enter a telephone number the office can reach you on.',
            'signup_note.required' => 'Tell us briefly how you would refer renters to us.',
            'signup_note.max' => 'Keep this to 1,000 characters or fewer.',
        ];
    }

    /** @return array{name: string, company: ?string, email: string, phone: ?string, signup_note: ?string} */
    public function details(): array
    {
        return $this->safe()->only(['name', 'company', 'email', 'phone', 'signup_note']) + ['company' => null];
    }
}
