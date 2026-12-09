<?php

namespace App\Http\Requests\Public;

use App\Domain\Notifications\SmsConsentService;
use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Public\Concerns\TrapsBots;
use Illuminate\Validation\Validator;

/**
 * The text message sign-up on /sms.  [D-35]
 *
 * Consent must be a deliberate act: the box is never pre-ticked, and
 * `accepted` refuses anything but a tick. Carriers reject an opt-in that a
 * person could have given without noticing.
 */
class SmsOptInRequest extends BaseFormRequest
{
    use TrapsBots;

    /** Named, not back(): see ContactRequest for why. */
    protected $redirectRoute = 'public.sms';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40'],
            'consent' => ['accepted'],
            ...$this->trapRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $validator->errors()->has('phone')
                && SmsConsentService::normalisePhone((string) $this->input('phone')) === null) {
                $validator->errors()->add(
                    'phone',
                    'Enter a US mobile number with its area code, for example (404) 555-0123.',
                );
            }
        });

        $this->checkTiming($validator, 'consent');
    }

    /** The validated number in E.164. Only call after validation has passed. */
    public function phone(): string
    {
        return (string) SmsConsentService::normalisePhone((string) $this->validated('phone'));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'website.prohibited' => $this->trapMessage(),
            'name.required' => 'Enter your name, so the office knows who signed up.',
            'phone.required' => 'Enter the mobile number you would like texts sent to.',
            'consent.accepted' => 'Tick the box to agree to receive text messages. '
                .'If you would rather not, you do not need to sign up.',
        ];
    }
}
